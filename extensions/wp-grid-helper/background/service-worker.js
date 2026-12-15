function throwError(message, code) {
  const err = new Error(message);
  err.code = code;
  throw err;
}

function normalizeBase(url) {
  let u = String(url || "").trim();
  u = u.replace(/\/+$/, "");
  u = u.replace(/\/wp-admin$/i, "");
  u = u.replace(/\/wp-login\.php$/i, "");
  u = u.replace(/\/wp-json$/i, "");
  return u;
}

async function getSettings() {
  const d = await chrome.storage.local.get([
    "wpBase",
    "wpUser",
    "wpAppPassword",
    "wpRestStyle",
  ]);
  return {
    wpBase: normalizeBase(d.wpBase),
    wpUser: String(d.wpUser || ""),
    wpAppPassword: String(d.wpAppPassword || ""),
    wpRestStyle: String(d.wpRestStyle || ""),
  };
}

function authHeader(user, password) {
  return "Basic " + btoa(unescape(encodeURIComponent(user + ":" + password)));
}

function appPassword(raw) {
  return String(raw || "").replace(/\s+/g, "");
}

const REST_STYLES = ["pretty", "pretty_slash", "query", "index"];

function buildRestUrl(base, route, style) {
  const qIndex = String(route).indexOf("?");
  const path = qIndex >= 0 ? route.slice(0, qIndex) : route;
  const qs = qIndex >= 0 ? route.slice(qIndex + 1) : "";
  if (style === "pretty") {
    return base + "/wp-json" + path + (qs ? "?" + qs : "");
  }
  if (style === "pretty_slash") {
    const withSlash = path.charAt(path.length - 1) === "/" ? path : path + "/";
    return base + "/wp-json" + withSlash + (qs ? "?" + qs : "");
  }
  const extra = qs ? "&" + qs : "";
  const encoded = encodeURIComponent(path);
  if (style === "query") {
    return base + "/?rest_route=" + encoded + extra;
  }
  return base + "/index.php?rest_route=" + encoded + extra;
}

function snippet(text) {
  return String(text || "")
    .replace(/\s+/g, " ")
    .trim()
    .slice(0, 160);
}

function parseRestBody(text, res) {
  const trimmed = String(text || "").trim();
  const ct = String(res.headers.get("content-type") || "").toLowerCase();
  const looksJson = trimmed.charAt(0) === "{" || trimmed.charAt(0) === "[";
  if (ct.indexOf("html") >= 0 || !looksJson) {
    const err = new Error(
      "Not REST JSON (" + res.status + "). Use the site home URL, not /wp-admin. " + snippet(trimmed)
    );
    err.code = "wp_not_json";
    throw err;
  }
  try {
    return JSON.parse(trimmed);
  } catch (_) {
    const err = new Error("Not REST JSON. " + snippet(trimmed));
    err.code = "wp_not_json";
    throw err;
  }
}

async function tryRest(base, route, opts, style) {
  const url = buildRestUrl(base, route, style);
  const res = await fetch(url, opts);
  const text = await res.text();
  const data = parseRestBody(text, res);
  if (!res.ok) {
    const msg =
      (data && (data.message || data.error || data.code)) ||
      "HTTP " + res.status;
    const err = new Error(String(msg));
    err.code = (data && data.code) || "http_" + res.status;
    err.status = res.status;
    throw err;
  }
  return data;
}

async function wpFetch(route, options) {
  const s = await getSettings();
  if (!s.wpBase) throwError("Set WordPress site URL in settings.", "no_base");
  if (!s.wpUser || !s.wpAppPassword) {
    throwError("Set WordPress login and Application Password.", "no_auth");
  }
  const headers = {
    Authorization: authHeader(s.wpUser, appPassword(s.wpAppPassword)),
    Accept: "application/json",
  };
  if (options && options.body) {
    headers["Content-Type"] = "application/json";
  }
  const opts = Object.assign(
    {
      method: (options && options.method) || "GET",
      headers: headers,
      credentials: "omit",
    },
    options || {}
  );
  const styles = [];
  if (s.wpRestStyle && REST_STYLES.indexOf(s.wpRestStyle) >= 0) styles.push(s.wpRestStyle);
  REST_STYLES.forEach((st) => {
    if (styles.indexOf(st) < 0) styles.push(st);
  });
  let lastErr = null;
  for (let i = 0; i < styles.length; i++) {
    try {
      const data = await tryRest(s.wpBase, route, opts, styles[i]);
      if (styles[i] !== s.wpRestStyle) {
        await chrome.storage.local.set({ wpRestStyle: styles[i] });
      }
      return data;
    } catch (e) {
      lastErr = e;
      if (e && e.code === "wp_not_json") continue;
      if (e && e.status === 401) throw e;
      if (e && e.status === 403) throw e;
      if (e && e.status === 404 && i < styles.length - 1) continue;
      if (i === styles.length - 1) throw e;
    }
  }
  throw lastErr || new Error("WordPress REST failed");
}

function ensureOk(data) {
  if (data && data.success === false) {
    throwError(data.error || data.code || "API error", data.code || "api_error");
  }
  return data || {};
}

const NS = "/easy-mcp-grids/v1";

chrome.runtime.onMessage.addListener((msg, _sender, reply) => {
  (async () => {
    if (!msg || !msg.type) throwError("No message type", "no_type");

    if (msg.type === "SAVE_SETTINGS") {
      const settings = msg.settings || {};
      const out = {};
      if (settings.wpBase != null) out.wpBase = normalizeBase(settings.wpBase);
      if (settings.wpUser != null) out.wpUser = String(settings.wpUser || "");
      if (settings.wpAppPassword != null && String(settings.wpAppPassword).trim()) {
        out.wpAppPassword = String(settings.wpAppPassword);
      }
      if (Object.keys(out).length) await chrome.storage.local.set(out);
      return { saved: true };
    }

    if (msg.type === "TEST_WP") {
      const data = ensureOk(await wpFetch(NS + "/grids", { method: "GET" }));
      const grids = Array.isArray(data.grids) ? data.grids : [];
      return {
        plugin: "easy-mcp-grids",
        grids_count: grids.length,
        grids: grids.map((g) => ({ id: g.id, name: g.name, slug: g.slug })),
      };
    }

    if (msg.type === "LIST_TABLES" || msg.type === "LIST_GRIDS") {
      const data = ensureOk(await wpFetch(NS + "/grids", { method: "GET" }));
      const grids = Array.isArray(data.grids) ? data.grids : [];
      return {
        tables: grids.map((g) => ({
          id: String(g.id),
          name: String(g.name || g.slug || g.id),
          slug: g.slug,
        })),
        grids: grids,
      };
    }

    // Load sheet page: POST /grids/get { grid_id, offset, limit }
    if (msg.type === "GET_GRID" || msg.type === "LIST_POSTS") {
      const q = msg.query || msg || {};
      const gridId = Number(q.grid_id || q.table || 0);
      if (!gridId) throwError("grid_id required", "no_grid");
      const search = String(q.search || "").trim();
      const limit = Math.min(2000, Math.max(1, Number(q.per_page || q.limit) || 500));
      const offset = Math.max(0, Number(q.offset || 0) || 0);

      if (search) {
        const body = {
          grid_id: gridId,
          op: "contains",
          value: search,
          offset: offset,
          limit: limit,
        };
        // single column if provided; else all columns (plugin default)
        const cols = q.search_columns;
        if (Array.isArray(cols) && cols.length === 1) {
          body.column = String(cols[0]);
        } else if (typeof cols === "string" && cols.trim() && cols.indexOf(",") < 0) {
          body.column = cols.trim();
        }
        return ensureOk(
          await wpFetch(NS + "/filter", {
            method: "POST",
            body: JSON.stringify(body),
          })
        );
      }

      return ensureOk(
        await wpFetch(NS + "/grids/get", {
          method: "POST",
          body: JSON.stringify({
            grid_id: gridId,
            offset: offset,
            limit: limit,
          }),
        })
      );
    }

    if (msg.type === "FILTER_ROWS") {
      const q = msg.query || {};
      const gridId = Number(q.grid_id || 0);
      if (!gridId) throwError("grid_id required", "no_grid");
      const body = {
        grid_id: gridId,
        op: q.op || "contains",
        value: q.value != null ? String(q.value) : "",
        offset: Math.max(0, Number(q.offset) || 0),
        limit: Math.min(2000, Math.max(1, Number(q.limit) || 200)),
      };
      if (q.column) body.column = String(q.column);
      if (q.key) body.key = String(q.key);
      return ensureOk(
        await wpFetch(NS + "/filter", {
          method: "POST",
          body: JSON.stringify(body),
        })
      );
    }

    // Patch cells: POST /cells { grid_id, patches: [{ row_id, cells: { key: { v } } }] }
    if (msg.type === "UPDATE_FIELDS" || msg.type === "PATCH_CELLS") {
      const gridId = Number(msg.grid_id || 0);
      const rowId = Number(msg.row_id || msg.post_id || 0);
      if (!gridId) throwError("grid_id required", "no_grid");
      if (!rowId) throwError("row_id required", "no_row");
      const fields = msg.fields || msg.cells || {};
      const cells = {};
      Object.keys(fields).forEach((k) => {
        const val = fields[k];
        if (val != null && typeof val === "object" && (val.v != null || val.value != null)) {
          cells[k] = val;
        } else {
          cells[k] = { v: val == null ? "" : String(val) };
        }
      });
      const data = ensureOk(
        await wpFetch(NS + "/cells", {
          method: "POST",
          body: JSON.stringify({
            grid_id: gridId,
            patches: [{ row_id: rowId, cells: cells }],
          }),
        })
      );
      const rows = Array.isArray(data.rows) ? data.rows : [];
      return rows[0] || { id: rowId, cells: cells };
    }

    if (msg.type === "DOWNLOAD_SAVE_AS") {
      const url = String(msg.url || "").trim();
      if (!url) throwError("url required", "no_url");
      let filename = String(msg.filename || "image.jpg").replace(/[\\/:*?"<>|]+/g, "_");
      if (!filename) filename = "image.jpg";
      const id = await chrome.downloads.download({
        url: url,
        filename: filename,
        saveAs: true,
        conflictAction: "uniquify",
      });
      return { id: id };
    }

    throwError("Unknown message: " + msg.type, "unknown_message");
  })()
    .then((result) => reply({ ok: true, result: result }))
    .catch((e) => reply({ ok: false, error: e.message || String(e) }));

  return true;
});
