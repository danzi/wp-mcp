(function () {
  const $ = (id) => document.getElementById(id);

  function t(key) {
    try {
      const msg = chrome.i18n.getMessage(key);
      if (msg) return msg;
    } catch (e) {}
    return key;
  }

  function applyI18n(root) {
    (root || document).querySelectorAll("[data-i18n]").forEach((el) => {
      const msg = t(el.getAttribute("data-i18n"));
      if (!msg) return;
      el.textContent = msg;
    });
    (root || document).querySelectorAll("[data-i18n-placeholder]").forEach((el) => {
      const msg = t(el.getAttribute("data-i18n-placeholder"));
      if (msg) el.setAttribute("placeholder", msg);
    });
    (root || document).querySelectorAll("[data-i18n-title]").forEach((el) => {
      const msg = t(el.getAttribute("data-i18n-title"));
      if (msg) el.setAttribute("title", msg);
    });
    const titleEl = document.querySelector("title[data-i18n]");
    if (titleEl) document.title = titleEl.textContent || document.title;
  }

  applyI18n(document);

  function send(type, payload) {
    return new Promise((resolve, reject) => {
      chrome.runtime.sendMessage(Object.assign({ type: type }, payload || {}), (res) => {
        if (chrome.runtime.lastError) {
          reject(new Error(chrome.runtime.lastError.message));
          return;
        }
        if (!res || !res.ok) {
          reject(new Error((res && res.error) || "failed"));
          return;
        }
        resolve(res.result);
      });
    });
  }

  function setStatus(text, ok) {
    const el = $("status");
    if (!el) return;
    el.textContent = text || "";
    el.style.color = ok === true ? "#a5d6a7" : ok === false ? "#ef9a9a" : "";
  }

  function persist(obj) {
    return chrome.storage.local.set(obj);
  }

  function parseList(raw) {
    return String(raw || "")
      .split(/[\n,]+/)
      .map((s) => s.trim())
      .filter(Boolean);
  }

  function defaultFieldChoices() {
    return { status: ["ready"] };
  }

  const STATUS_PALETTE = ["#66bb6a", "#42a5f5", "#ffc107", "#ef5350", "#ab47bc", "#26c6da", "#ff7043", "#8d6e63"];

  function defaultStatusColors() {
    return { ready: "#66bb6a" };
  }

  function parseStatusColors(raw) {
    if (raw == null) return defaultStatusColors();
    if (typeof raw !== "object" || Array.isArray(raw)) return {};
    const out = {};
    Object.keys(raw).forEach((k) => {
      const key = String(k || "").trim();
      const c = String(raw[k] || "").trim();
      if (!key || !/^#[0-9a-fA-F]{6}$/.test(c)) return;
      out[key] = c.toLowerCase();
    });
    return out;
  }

  function nextStatusColor(used) {
    const have = used || [];
    for (let i = 0; i < STATUS_PALETTE.length; i++) {
      if (have.indexOf(STATUS_PALETTE[i]) < 0) return STATUS_PALETTE[i];
    }
    return STATUS_PALETTE[have.length % STATUS_PALETTE.length];
  }

  function parseChoices(raw) {
    if (!raw || typeof raw !== "object" || Array.isArray(raw)) return defaultFieldChoices();
    const out = {};
    Object.keys(raw).forEach((k) => {
      const key = String(k || "").trim();
      if (!key) return;
      out[key] = parseList(Array.isArray(raw[k]) ? raw[k].join("\n") : raw[k]);
    });
    return Object.keys(out).length ? out : defaultFieldChoices();
  }

  let fieldChoices = defaultFieldChoices();

  function collectChoices() {
    const host = $("fieldChoicesList");
    const out = Object.assign({}, fieldChoices);
    if (!host) return out;
    const cards = host.querySelectorAll("[data-choice-field]");
    if (!cards.length) return out;
    cards.forEach((card) => {
      const key = String(card.getAttribute("data-choice-field") || "").trim();
      if (!key) return;
      const vals = [];
      card.querySelectorAll(".choice-val").forEach((inp) => {
        const v = String(inp.value || "").trim();
        if (v) vals.push(v);
      });
      out[key] = vals;
    });
    fieldChoices = out;
    return out;
  }

  function renderChoices() {
    const host = $("fieldChoicesList");
    if (!host) return;
    const prev = Object.assign({}, fieldChoices, collectChoices());
    const fields = parseList($("gridEditableFields") ? $("gridEditableFields").value : "");
    host.innerHTML = "";
    if (!fields.length) {
      const p = document.createElement("p");
      p.className = "muted";
      p.textContent = t("noEditableFields");
      host.appendChild(p);
      return;
    }
    fields.forEach((field) => {
      const card = document.createElement("div");
      card.className = "choice-card";
      card.setAttribute("data-choice-field", field);
      const tog = document.createElement("button");
      tog.type = "button";
      tog.className = "choice-toggle";
      tog.textContent = field;
      const body = document.createElement("div");
      body.className = "choice-body hidden";
      const add = document.createElement("button");
      add.type = "button";
      add.className = "secondary choice-add";
      add.textContent = "+ " + t("addValue");
      function addRow(value) {
        const row = document.createElement("div");
        row.className = "choice-row";
        const inp = document.createElement("input");
        inp.type = "text";
        inp.className = "choice-val";
        inp.value = value || "";
        inp.addEventListener("change", saveGrid);
        const del = document.createElement("button");
        del.type = "button";
        del.className = "secondary";
        del.textContent = t("deleteValue");
        del.addEventListener("click", () => {
          row.remove();
          saveGrid();
        });
        row.appendChild(inp);
        row.appendChild(del);
        body.appendChild(row);
      }
      add.addEventListener("click", () => addRow(""));
      body.appendChild(add);
      (prev[field] || []).forEach((v) => addRow(v));
      tog.addEventListener("click", () => body.classList.toggle("hidden"));
      card.appendChild(tog);
      card.appendChild(body);
      host.appendChild(card);
    });
  }

  function collectStatusColors() {
    const host = $("statusColorsList");
    const out = {};
    if (!host) return defaultStatusColors();
    host.querySelectorAll(".status-color-row").forEach((row) => {
      const key = String((row.querySelector(".status-key") || {}).value || "").trim();
      const color = String((row.querySelector(".status-color") || {}).value || "").trim();
      if (!key || !/^#[0-9a-fA-F]{6}$/.test(color)) return;
      out[key] = color.toLowerCase();
    });
    return out;
  }

  function addStatusColorRow(host, key, color) {
    const row = document.createElement("div");
    row.className = "status-color-row";
    const inp = document.createElement("input");
    inp.type = "text";
    inp.className = "status-key";
    inp.placeholder = "ready";
    inp.value = key || "";
    inp.addEventListener("change", saveGrid);
    const col = document.createElement("input");
    col.type = "color";
    col.className = "status-color";
    col.value = color || "#66bb6a";
    col.addEventListener("change", saveGrid);
    const pal = document.createElement("div");
    pal.className = "status-palette";
    STATUS_PALETTE.forEach((hex) => {
      const sw = document.createElement("button");
      sw.type = "button";
      sw.className = "status-swatch" + (hex === col.value ? " is-on" : "");
      sw.style.background = hex;
      sw.addEventListener("click", () => {
        col.value = hex;
        pal.querySelectorAll(".status-swatch").forEach((s) => s.classList.remove("is-on"));
        sw.classList.add("is-on");
        saveGrid();
      });
      pal.appendChild(sw);
    });
    const del = document.createElement("button");
    del.type = "button";
    del.className = "secondary";
    del.textContent = t("deleteValue");
    del.addEventListener("click", () => {
      row.remove();
      saveGrid();
    });
    row.appendChild(inp);
    row.appendChild(col);
    row.appendChild(pal);
    row.appendChild(del);
    host.appendChild(row);
  }

  function renderStatusColors(map) {
    const host = $("statusColorsList");
    if (!host) return;
    const prev = Object.assign({}, map || collectStatusColors());
    host.innerHTML = "";
    const keys = Object.keys(prev);
    if (!keys.length) {
      addStatusColorRow(host, "ready", "#66bb6a");
      return;
    }
    keys.forEach((k) => addStatusColorRow(host, k, prev[k]));
  }

  document.querySelectorAll(".tabs button").forEach((btn) => {
    btn.addEventListener("click", () => {
      document.querySelectorAll(".tabs button").forEach((b) => b.classList.remove("active"));
      document.querySelectorAll(".tab").forEach((tabEl) => tabEl.classList.remove("active"));
      btn.classList.add("active");
      const tab = $("tab-" + btn.getAttribute("data-tab"));
      if (tab) tab.classList.add("active");
    });
  });

  const SIZES = ["s", "m", "l", "xl"];
  const sizeBox = $("popupSizes");
  if (sizeBox) {
    SIZES.forEach((s) => {
      const b = document.createElement("button");
      b.type = "button";
      b.className = "size-btn";
      b.textContent = s.toUpperCase();
      b.dataset.size = s;
      b.addEventListener("click", () => {
        document.body.className = "popup size-" + s;
        sizeBox.querySelectorAll("button").forEach((x) => x.classList.remove("active"));
        b.classList.add("active");
        persist({ popupSize: s });
      });
      sizeBox.appendChild(b);
    });
  }

  async function load() {
    const d = await chrome.storage.local.get([
      "wpBase", "wpUser", "wpAppPassword", "panelRefreshSec", "domainRegexps",
      "gridAnchorField", "gridAnchorOp", "gridAnchorValue",
      "gridWindowBefore", "gridWindowAfter",
      "gridThumbField", "gridTitleField", "gridDescriptionField",
      "gridDisplayFields", "gridSearchColumns", "gridEditableFields", "gridFieldChoices",
      "gridStatusField", "gridStatusColors",
      "gridListOrder", "gridListPerPage",
      "popupSize", "panelFabMode", "panelFabEdge", "panelFabLook",
      "panelPosSetup", "panelEdgeHideDelayMs", "panelModalHideDelayMs",
      "panelOpenOnHover", "panelTopPct",
    ]);

    $("wpBase").value = d.wpBase || "";
    $("wpUser").value = d.wpUser || "";
    $("wpAppPassword").value = d.wpAppPassword || "";
    $("panelRefreshSec").value = d.panelRefreshSec != null ? d.panelRefreshSec : 0;
    $("domainRegexps").value = Array.isArray(d.domainRegexps)
      ? d.domainRegexps.join("\n")
      : String(d.domainRegexps || "");

    $("gridAnchorField").value = d.gridAnchorField != null ? d.gridAnchorField : "status";
    $("gridAnchorOp").value = d.gridAnchorOp || "eq";
    $("gridAnchorValue").value = d.gridAnchorValue != null ? d.gridAnchorValue : "ready";
    $("gridWindowBefore").value = d.gridWindowBefore != null ? d.gridWindowBefore : 5;
    $("gridWindowAfter").value = d.gridWindowAfter != null ? d.gridWindowAfter : 5;
    $("gridThumbField").value = d.gridThumbField != null ? d.gridThumbField : "pin_image_url";
    $("gridTitleField").value = d.gridTitleField != null ? d.gridTitleField : "title";
    $("gridDescriptionField").value = d.gridDescriptionField != null ? d.gridDescriptionField : "description";
    $("gridDisplayFields").value = Array.isArray(d.gridDisplayFields)
      ? d.gridDisplayFields.join(", ")
      : String(d.gridDisplayFields || "id, title, description, status, pin_image_url");
    $("gridSearchColumns").value = Array.isArray(d.gridSearchColumns)
      ? d.gridSearchColumns.join(", ")
      : String(d.gridSearchColumns || "title, description");
    $("gridEditableFields").value = Array.isArray(d.gridEditableFields)
      ? d.gridEditableFields.join(", ")
      : String(d.gridEditableFields || "status");
    fieldChoices = parseChoices(d.gridFieldChoices);
    renderChoices();
    $("gridStatusField").value = d.gridStatusField != null ? d.gridStatusField : "status";
    renderStatusColors(parseStatusColors(d.gridStatusColors));
    $("gridListOrder").value = d.gridListOrder || "date_desc";
    $("gridListPerPage").value = d.gridListPerPage != null ? d.gridListPerPage : 100;

    const size = SIZES.indexOf(d.popupSize) >= 0 ? d.popupSize : "m";
    document.body.className = "popup size-" + size;
    if (sizeBox) {
      sizeBox.querySelectorAll("button").forEach((b) => {
        b.classList.toggle("active", b.dataset.size === size);
      });
    }

    const mode = d.panelFabMode || "fixed";
    document.querySelectorAll('input[name="fabMode"]').forEach((r) => {
      r.checked = r.value === mode;
    });
    $("panelFabEdge").value = d.panelFabEdge || "right";
    $("panelFabLook").value = d.panelFabLook || "bookmark";
    $("panelPosSetup").checked = !!d.panelPosSetup;
    $("panelEdgeHideDelayMs").value = d.panelEdgeHideDelayMs != null ? d.panelEdgeHideDelayMs : 1000;
    $("panelModalHideDelayMs").value = d.panelModalHideDelayMs != null ? d.panelModalHideDelayMs : 0;
    $("panelOpenOnHover").checked = !!d.panelOpenOnHover;
    $("panelTopPct").value = d.panelTopPct != null ? d.panelTopPct : 50;
  }

  document.querySelectorAll('input[name="fabMode"]').forEach((r) => {
    r.addEventListener("change", () => {
      if (r.checked) persist({ panelFabMode: r.value });
    });
  });
  $("panelFabEdge").addEventListener("change", () => persist({ panelFabEdge: $("panelFabEdge").value }));
  $("panelFabLook").addEventListener("change", () => persist({ panelFabLook: $("panelFabLook").value }));
  $("panelPosSetup").addEventListener("change", () => persist({ panelPosSetup: $("panelPosSetup").checked }));
  $("panelEdgeHideDelayMs").addEventListener("change", () =>
    persist({ panelEdgeHideDelayMs: Number($("panelEdgeHideDelayMs").value) || 0 })
  );
  $("panelModalHideDelayMs").addEventListener("change", () =>
    persist({ panelModalHideDelayMs: Number($("panelModalHideDelayMs").value) || 0 })
  );
  $("panelOpenOnHover").addEventListener("change", () =>
    persist({ panelOpenOnHover: $("panelOpenOnHover").checked })
  );
  $("panelTopPct").addEventListener("change", () =>
    persist({ panelTopPct: Number($("panelTopPct").value) || 50 })
  );

  function persistRefreshSec() {
    let n = Math.round(Number($("panelRefreshSec").value) || 0);
    if (n < 0) n = 0;
    if (n > 300) n = 300;
    if (n > 0 && n < 1) n = 1;
    $("panelRefreshSec").value = n;
    persist({ panelRefreshSec: n });
  }
  $("panelRefreshSec").addEventListener("change", persistRefreshSec);
  $("panelRefreshSec").addEventListener("input", persistRefreshSec);

  function saveGrid() {
    return persist({
      gridAnchorField: $("gridAnchorField").value.trim() || "status",
      gridAnchorOp: $("gridAnchorOp").value,
      gridAnchorValue: $("gridAnchorValue").value.trim() || "ready",
      gridWindowBefore: Math.max(0, Number($("gridWindowBefore").value) || 0),
      gridWindowAfter: Math.max(0, Number($("gridWindowAfter").value) || 0),
      gridThumbField: $("gridThumbField").value.trim(),
      gridTitleField: $("gridTitleField").value.trim() || "title",
      gridDescriptionField: $("gridDescriptionField").value.trim(),
      gridDisplayFields: parseList($("gridDisplayFields").value),
      gridSearchColumns: parseList($("gridSearchColumns").value),
      gridEditableFields: parseList($("gridEditableFields").value).length
        ? parseList($("gridEditableFields").value)
        : ["status"],
      gridFieldChoices: collectChoices(),
      gridStatusField: $("gridStatusField").value.trim() || "status",
      gridStatusColors: collectStatusColors(),
      gridListOrder: $("gridListOrder").value,
      gridListPerPage: Math.max(10, Math.min(200, Number($("gridListPerPage").value) || 100)),
    });
  }

  [
    "gridAnchorField", "gridAnchorOp", "gridAnchorValue",
    "gridWindowBefore", "gridWindowAfter",
    "gridThumbField", "gridTitleField", "gridDescriptionField",
    "gridDisplayFields", "gridSearchColumns", "gridEditableFields", "gridStatusField",
    "gridListOrder", "gridListPerPage",
  ].forEach((id) => {
    const node = $(id);
    if (node) {
      node.addEventListener("change", saveGrid);
      if (node.tagName === "TEXTAREA" || node.tagName === "INPUT") {
        node.addEventListener("blur", saveGrid);
      }
    }
  });
  if ($("gridEditableFields")) {
    $("gridEditableFields").addEventListener("input", renderChoices);
  }
  if ($("statusColorAdd")) {
    $("statusColorAdd").addEventListener("click", () => {
      const host = $("statusColorsList");
      if (!host) return;
      const used = [];
      host.querySelectorAll(".status-color").forEach((inp) => used.push(inp.value));
      addStatusColorRow(host, "", nextStatusColor(used));
      saveGrid();
    });
  }

  $("save").addEventListener("click", async () => {
    try {
      const password = $("wpAppPassword").value.trim();
      await send("SAVE_SETTINGS", {
        settings: {
          wpBase: $("wpBase").value.trim(),
          wpUser: $("wpUser").value.trim(),
          wpAppPassword: password || undefined,
        },
      });
      if (password) await chrome.storage.local.set({ wpAppPassword: password });
      await persist({
        domainRegexps: parseList($("domainRegexps").value),
        panelRefreshSec: Math.max(0, Number($("panelRefreshSec").value) || 0),
      });
      saveGrid();
      setStatus(t("saved") + ".", true);
    } catch (e) {
      setStatus(e.message, false);
    }
  });

  $("test").addEventListener("click", async () => {
    try {
      setStatus(t("checking"));
      const password = $("wpAppPassword").value.trim();
      await send("SAVE_SETTINGS", {
        settings: {
          wpBase: $("wpBase").value.trim(),
          wpUser: $("wpUser").value.trim(),
          wpAppPassword: password || undefined,
        },
      });
      if (password) await chrome.storage.local.set({ wpAppPassword: password });
      const r = await send("TEST_WP");
      const grids = Array.isArray(r.grids) ? r.grids : [];
      let line = t("testOk") + " " + (r.grids_count != null ? r.grids_count : grids.length);
      if (grids.length) line += " — " + grids.map((g) => (g.name || g.id)).join(", ");
      setStatus(line, true);
    } catch (e) {
      setStatus(e.message, false);
    }
  });

  const SETTINGS_KIND = "wp-grid-helper-settings";

  async function flushAllSettings() {
    const password = $("wpAppPassword").value.trim();
    await persist({
      wpBase: $("wpBase").value.trim(),
      wpUser: $("wpUser").value.trim(),
      domainRegexps: parseList($("domainRegexps").value),
      panelRefreshSec: Math.max(0, Number($("panelRefreshSec").value) || 0),
    });
    if (password) await persist({ wpAppPassword: password });
    await saveGrid();
  }

  $("exportSettings").addEventListener("click", async () => {
    try {
      await flushAllSettings();
      const settings = await chrome.storage.local.get(null);
      const pack = {
        kind: SETTINGS_KIND,
        version: 1,
        exportedAt: new Date().toISOString(),
        settings: settings,
      };
      const blob = new Blob([JSON.stringify(pack, null, 2)], { type: "application/json" });
      const url = URL.createObjectURL(blob);
      const a = document.createElement("a");
      a.href = url;
      a.download = "wp-grid-helper-settings.json";
      document.body.appendChild(a);
      a.click();
      a.remove();
      window.setTimeout(function () { URL.revokeObjectURL(url); }, 1000);
      setStatus(t("exported"), true);
    } catch (e) {
      setStatus(e.message, false);
    }
  });

  $("importSettings").addEventListener("click", () => {
    $("importFile").value = "";
    $("importFile").click();
  });

  $("importFile").addEventListener("change", async () => {
    const file = $("importFile").files && $("importFile").files[0];
    if (!file) return;
    try {
      const pack = JSON.parse(await file.text());
      if (!pack || pack.kind !== SETTINGS_KIND || !pack.settings || typeof pack.settings !== "object" || Array.isArray(pack.settings)) {
        throw new Error(t("importInvalid"));
      }
      await chrome.storage.local.set(pack.settings);
      const s = pack.settings;
      if (s.wpBase || s.wpUser || s.wpAppPassword) {
        await send("SAVE_SETTINGS", {
          settings: {
            wpBase: s.wpBase || "",
            wpUser: s.wpUser || "",
            wpAppPassword: s.wpAppPassword || undefined,
          },
        });
      }
      await load();
      setStatus(t("imported"), true);
    } catch (e) {
      setStatus(e.message, false);
    }
  });

  load().catch((e) => setStatus(e.message, false));
})();
