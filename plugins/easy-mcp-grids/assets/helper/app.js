(function () {
  const cfg = window.EMG_HELPER || {};
  const apiRoot = String(cfg.root || "");
  const SETTINGS_KEY = "emg_helper_settings";

  function t(key) {
    const pack = cfg.i18n || {};
    return pack[key] || key;
  }

  function throwError(message) {
    throw new Error(message || t("requestFailed"));
  }

  function request(path, method, body) {
    const headers = {
      "X-WP-Nonce": String(cfg.nonce || ""),
      Accept: "application/json",
    };
    const opts = {
      method: method || "GET",
      headers: headers,
      credentials: "same-origin",
    };
    if (body) {
      headers["Content-Type"] = "application/json";
      opts.body = JSON.stringify(body);
    }
    return fetch(apiRoot + path, opts).then(function (res) {
      if (res.status === 401 || res.status === 403) {
        window.location.reload();
        throwError(t("sessionExpired"));
      }
      return res.json().then(function (data) {
        if (!data || data.success === false) {
          throwError((data && (data.error || data.message)) || t("requestFailed"));
        }
        return data;
      });
    });
  }

  function markCopied(btn) {
    if (!btn) return;
    const prev = btn.getAttribute("data-copy-label") || btn.textContent;
    btn.setAttribute("data-copy-label", prev);
    btn.textContent = t("copied");
    btn.classList.add("fh-btn-copied");
    clearTimeout(btn._copiedTimer);
    btn._copiedTimer = setTimeout(function () {
      btn.textContent = btn.getAttribute("data-copy-label") || prev;
      btn.classList.remove("fh-btn-copied");
    }, 1400);
  }

  function copyText(text, btn) {
    const value = text == null ? "" : String(text);
    return navigator.clipboard.writeText(value).then(function () {
      markCopied(btn);
      setStatus(t("copied"), "ok");
    }).catch(function () {
      const ta = document.createElement("textarea");
      ta.value = value;
      ta.style.cssText = "position:fixed;left:-9999px";
      document.body.appendChild(ta);
      ta.select();
      document.execCommand("copy");
      ta.remove();
      markCopied(btn);
      setStatus(t("copied"), "ok");
    });
  }

  function markAction(btn, label) {
    if (!btn) return;
    const prev = btn.getAttribute("data-copy-label") || btn.textContent;
    btn.setAttribute("data-copy-label", prev);
    btn.textContent = label;
    btn.classList.add("fh-btn-copied");
    clearTimeout(btn._copiedTimer);
    btn._copiedTimer = setTimeout(function () {
      btn.textContent = btn.getAttribute("data-copy-label") || prev;
      btn.classList.remove("fh-btn-copied");
    }, 1400);
  }

  function el(tag, className, text) {
    const node = document.createElement(tag);
    if (className) node.className = className;
    if (text != null) node.textContent = text;
    return node;
  }

  function statusColor(phase) {
    if (phase === "err") return "#ef9a9a";
    if (phase === "ok") return "#a5d6a7";
    if (phase === "wait") return "#ffd54f";
    return "#9ecbff";
  }

  const state = {
    settings: {
      anchorField: "status",
      anchorOp: "eq",
      anchorValue: "ready",
      windowBefore: 5,
      windowAfter: 5,
      thumbField: "",
      titleField: "",
      descriptionField: "",
      displayFields: [],
      searchColumns: [],
      listPerPage: 500,
      editableFields: ["status"],
      fieldChoices: { status: ["ready"] },
      statusField: "status",
      statusColors: { ready: "#66bb6a" },
    },
    tables: [],
    tableId: "",
    columns: [],
    query: { search: "", offset: 0, limit: 500 },
    allRows: [],
    windowRows: [],
    anchorIndex: -1,
    total: 0,
    selected: null,
    view: "list",
    loadToken: 0,
    pollTimer: null,
    refreshSec: 0,
    didFocusAnchor: false,
  };

  let ui = null;

  function setStatus(text, phase) {
    if (!ui || !ui.status) return;
    ui.status.textContent = text || "";
    ui.status.style.color = statusColor(phase);
  }

  function plainText(raw) {
    if (raw == null) return "";
    if (typeof raw === "object") {
      if (raw.v != null) raw = raw.v;
      else if (raw.value != null) raw = raw.value;
      else if (raw.text != null) raw = raw.text;
      else return "";
    }
    let s = String(raw);
    s = s.replace(/<[^>]*>/g, " ");
    s = s.replace(/&nbsp;/gi, " ").replace(/&#160;/g, " ");
    s = s.replace(/[\u00A0\u200B-\u200D\uFEFF]/g, " ");
    s = s.replace(/\s+/g, " ").trim();
    return s;
  }

  function resolveColKey(name) {
    const want = String(name || "").trim();
    if (!want) return want;
    const cols = state.columns || [];
    const low = want.toLowerCase();
    let i;
    for (i = 0; i < cols.length; i++) {
      if (String(cols[i].key || "") === want) return cols[i].key;
    }
    for (i = 0; i < cols.length; i++) {
      if (String(cols[i].key || "").toLowerCase() === low) return cols[i].key;
    }
    for (i = 0; i < cols.length; i++) {
      if (String(cols[i].title || "").toLowerCase() === low) return cols[i].key;
    }
    return want;
  }

  function pickCell(row, key) {
    if (!row || !key) return null;
    const want = resolveColKey(key);
    const wantLow = want.toLowerCase();
    const cells = row.cells && typeof row.cells === "object" ? row.cells : null;
    if (cells) {
      if (Object.prototype.hasOwnProperty.call(cells, want)) return cells[want];
      const hit = Object.keys(cells).find(function (k) {
        return String(k).toLowerCase() === wantLow;
      });
      if (hit) return cells[hit];
    }
    if (Object.prototype.hasOwnProperty.call(row, want)) return row[want];
    const hitRow = Object.keys(row).find(function (k) {
      return k !== "cells" && String(k).toLowerCase() === wantLow;
    });
    return hitRow ? row[hitRow] : null;
  }

  function cellValue(row, key) {
    return plainText(pickCell(row, key));
  }

  function matchesAnchor(row) {
    const s = state.settings;
    const val = cellValue(row, s.anchorField);
    const target = plainText(s.anchorValue);
    const op = s.anchorOp || "eq";
    const a = val.toLowerCase();
    const b = target.toLowerCase();
    if (op === "eq") return a === b;
    if (op === "neq") return a !== b;
    if (op === "contains") return a.indexOf(b) >= 0;
    if (op === "empty") return val === "";
    if (op === "notempty") return val !== "";
    return a === b;
  }

  function computeWindow(rows) {
    const before = Math.max(0, Number(state.settings.windowBefore) || 0);
    const after = Math.max(0, Number(state.settings.windowAfter) || 0);
    let anchorIdx = -1;
    for (let i = rows.length - 1; i >= 0; i--) {
      if (matchesAnchor(rows[i])) {
        anchorIdx = i;
        break;
      }
    }
    state.anchorIndex = anchorIdx;
    if (anchorIdx < 0) {
      return rows.slice(0, before + after + 1);
    }
    const from = Math.max(0, anchorIdx - before);
    const to = Math.min(rows.length, anchorIdx + after + 1);
    return rows.slice(from, to);
  }

  function parseList(raw) {
    if (Array.isArray(raw)) return raw.map(String).filter(Boolean);
    return String(raw || "")
      .split(/[\n,]+/)
      .map(function (s) { return s.trim(); })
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
    Object.keys(raw).forEach(function (k) {
      const key = String(k || "").trim();
      const c = String(raw[k] || "").trim();
      if (!key || !/^#[0-9a-fA-F]{6}$/.test(c)) return;
      out[key] = c.toLowerCase();
    });
    return out;
  }

  function nextStatusColor(used) {
    const have = used || [];
    let i = 0;
    for (; i < STATUS_PALETTE.length; i++) {
      if (have.indexOf(STATUS_PALETTE[i]) < 0) return STATUS_PALETTE[i];
    }
    return STATUS_PALETTE[have.length % STATUS_PALETTE.length];
  }

  function hexAlpha(hex, a) {
    const h = String(hex || "").replace("#", "");
    if (h.length !== 6) return hex;
    const n = parseInt(h, 16);
    return "rgba(" + ((n >> 16) & 255) + "," + ((n >> 8) & 255) + "," + (n & 255) + "," + a + ")";
  }

  function contrastText(hex) {
    const h = String(hex || "").replace("#", "");
    if (h.length !== 6) return "#fff";
    const n = parseInt(h, 16);
    const r = ((n >> 16) & 255) / 255;
    const g = ((n >> 8) & 255) / 255;
    const b = (n & 255) / 255;
    const lum = 0.2126 * r + 0.7152 * g + 0.0722 * b;
    return lum > 0.58 ? "#111" : "#fff";
  }

  function statusStyle(row) {
    const field = state.settings.statusField || "status";
    const val = cellValue(row, field);
    if (!val) return null;
    const map = state.settings.statusColors || {};
    const want = val.toLowerCase();
    const hit = Object.keys(map).find(function (k) {
      return plainText(k).toLowerCase() === want;
    });
    if (!hit) return null;
    return { value: val, color: map[hit] };
  }

  function statusOptions() {
    const map = state.settings.statusColors || {};
    const seen = {};
    const out = [];
    function add(raw) {
      const s = plainText(raw);
      if (!s) return;
      const k = s.toLowerCase();
      if (seen[k]) return;
      seen[k] = true;
      let color = "#546e7a";
      const hit = Object.keys(map).find(function (n) { return plainText(n).toLowerCase() === k; });
      if (hit) color = map[hit];
      out.push({ value: s, color: color });
    }
    Object.keys(map).forEach(add);
    choicesFor(state.settings.statusField || "status").forEach(add);
    return out;
  }

  function closeStatusMenu() {
    document.querySelectorAll(".wfh-status-chip-wrap.is-open").forEach(function (n) { n.classList.remove("is-open"); });
    document.querySelectorAll(".wfh-status-menu").forEach(function (n) { n.remove(); });
  }

  function saveRowStatus(row, value) {
    const colKey = resolveColKey(state.settings.statusField || "status");
    setStatus(t("saving"), "wait");
    const cells = {};
    cells[colKey] = { v: value };
    request("cells", "POST", {
      grid_id: Number(state.tableId),
      patches: [{ row_id: row.id, cells: cells }],
    }).then(function (saved) {
      const rows = Array.isArray(saved.rows) ? saved.rows : [];
      const id = Number(row.id);
      if (rows[0]) {
        state.allRows = state.allRows.map(function (r) {
          return Number(r.id) === id ? Object.assign({}, r, rows[0]) : r;
        });
        if (state.selected && Number(state.selected.id) === id) {
          state.selected = Object.assign({}, state.selected, rows[0]);
        }
      } else {
        state.allRows = state.allRows.map(function (r) {
          if (Number(r.id) !== id) return r;
          const next = Object.assign({}, r, { cells: Object.assign({}, r.cells || {}) });
          const prev = next.cells[colKey] && typeof next.cells[colKey] === "object" ? next.cells[colKey] : {};
          next.cells[colKey] = Object.assign({}, prev, { v: value });
          return next;
        });
      }
      state.windowRows = computeWindow(state.allRows);
      setStatus(t("saved") + " " + colKey, "ok");
      renderList();
    }).catch(function (e) {
      setStatus(e.message, "err");
    });
  }

  function openStatusMenu(wrap, row) {
    const opts = statusOptions();
    if (!opts.length) return;
    closeStatusMenu();
    wrap.classList.add("is-open");
    const cur = cellValue(row, state.settings.statusField || "status").toLowerCase();
    const menu = el("div", "wfh-status-menu");
    opts.forEach(function (opt) {
      const btn = el("button", "wfh-status-menu-item", opt.value);
      btn.type = "button";
      btn.style.background = opt.color;
      btn.style.color = contrastText(opt.color);
      if (opt.value.toLowerCase() === cur) btn.classList.add("is-on");
      function stopRow(e) { e.stopPropagation(); }
      btn.addEventListener("pointerdown", stopRow);
      btn.addEventListener("touchstart", stopRow, { passive: true });
      btn.addEventListener("click", function (e) {
        e.preventDefault();
        e.stopPropagation();
        closeStatusMenu();
        if (opt.value.toLowerCase() === cur) return;
        saveRowStatus(row, opt.value);
      });
      menu.appendChild(btn);
    });
    const host = document.getElementById("emg-helper-body") || document.body;
    host.appendChild(menu);
    const r = wrap.getBoundingClientRect();
    const hr = host.getBoundingClientRect();
    menu.style.position = "absolute";
    menu.style.left = Math.max(4, r.left - hr.left + host.scrollLeft) + "px";
    const below = r.bottom - hr.top + host.scrollTop + 4;
    const mh = menu.offsetHeight || 80;
    if (r.bottom + mh > hr.bottom - 4) {
      menu.style.top = Math.max(4, r.top - hr.top + host.scrollTop - mh - 4) + "px";
    } else {
      menu.style.top = below + "px";
    }
  }

  function parseChoices(raw) {
    if (!raw || typeof raw !== "object" || Array.isArray(raw)) return defaultFieldChoices();
    const out = {};
    Object.keys(raw).forEach(function (k) {
      const key = String(k || "").trim();
      if (!key) return;
      out[key] = parseList(Array.isArray(raw[k]) ? raw[k].join("\n") : raw[k]);
    });
    return Object.keys(out).length ? out : defaultFieldChoices();
  }

  function choicesFor(key) {
    const map = state.settings.fieldChoices || {};
    const resolved = resolveColKey(key);
    const names = [key, resolved];
    Object.keys(map).forEach(function (k) {
      if (resolveColKey(k) === resolved) names.push(k);
    });
    for (let i = 0; i < names.length; i++) {
      if (Array.isArray(map[names[i]])) return map[names[i]].map(String);
    }
    return [];
  }

  function loadGridSettings() {
    let d = {};
    try {
      d = JSON.parse(window.localStorage.getItem(SETTINGS_KEY) || "{}") || {};
    } catch (e) {
      d = {};
    }
    if (d.gridAnchorField != null) state.settings.anchorField = String(d.gridAnchorField);
    if (d.gridAnchorOp != null) state.settings.anchorOp = String(d.gridAnchorOp);
    if (d.gridAnchorValue != null) state.settings.anchorValue = String(d.gridAnchorValue);
    if (d.gridWindowBefore != null) state.settings.windowBefore = Math.max(0, Number(d.gridWindowBefore) || 0);
    if (d.gridWindowAfter != null) state.settings.windowAfter = Math.max(0, Number(d.gridWindowAfter) || 0);
    if (d.gridThumbField != null) state.settings.thumbField = String(d.gridThumbField);
    if (d.gridTitleField != null) state.settings.titleField = String(d.gridTitleField);
    if (d.gridDescriptionField != null) state.settings.descriptionField = String(d.gridDescriptionField);
    if (d.gridDisplayFields != null) state.settings.displayFields = parseList(d.gridDisplayFields);
    if (d.gridSearchColumns != null) state.settings.searchColumns = parseList(d.gridSearchColumns);
    if (d.gridListPerPage != null) state.settings.listPerPage = Math.max(10, Math.min(2000, Number(d.gridListPerPage) || 500));
    if (d.gridEditableFields != null) state.settings.editableFields = parseList(d.gridEditableFields);
    if (d.gridFieldChoices != null) state.settings.fieldChoices = parseChoices(d.gridFieldChoices);
    if (d.gridStatusField != null) state.settings.statusField = String(d.gridStatusField);
    if (d.gridStatusColors != null) state.settings.statusColors = parseStatusColors(d.gridStatusColors);
    if (d.gridSelectedTable != null) state.tableId = String(d.gridSelectedTable || "");
    state.refreshSec = Math.max(0, Number(d.panelRefreshSec) || 0);
    state.query.limit = state.settings.listPerPage;
    fillSettingsForm();
  }

  function persistSettings(extra) {
    let d = {};
    try {
      d = JSON.parse(window.localStorage.getItem(SETTINGS_KEY) || "{}") || {};
    } catch (e) {
      d = {};
    }
    Object.keys(extra || {}).forEach(function (k) {
      d[k] = extra[k];
    });
    window.localStorage.setItem(SETTINGS_KEY, JSON.stringify(d));
  }

  function fillSettingsForm() {
    function setVal(id, v) {
      const n = document.getElementById(id);
      if (n) n.value = v == null ? "" : String(v);
    }
    setVal("gridAnchorField", state.settings.anchorField);
    setVal("gridAnchorOp", state.settings.anchorOp);
    setVal("gridAnchorValue", state.settings.anchorValue);
    setVal("gridWindowBefore", state.settings.windowBefore);
    setVal("gridWindowAfter", state.settings.windowAfter);
    setVal("gridThumbField", state.settings.thumbField);
    setVal("gridTitleField", state.settings.titleField);
    setVal("gridDescriptionField", state.settings.descriptionField);
    setVal("gridSearchColumns", (state.settings.searchColumns || []).join(", "));
    setVal("gridDisplayFields", (state.settings.displayFields || []).join(", "));
    setVal("gridEditableFields", (state.settings.editableFields || []).join(", "));
    setVal("gridStatusField", state.settings.statusField);
    setVal("gridListPerPage", state.settings.listPerPage);
    setVal("panelRefreshSec", state.refreshSec);
    renderChoicesEditor();
    renderStatusColorsEditor();
  }

  function readSettingsForm() {
    function val(id) {
      const n = document.getElementById(id);
      return n ? n.value : "";
    }
    const next = {
      gridAnchorField: val("gridAnchorField") || "status",
      gridAnchorOp: val("gridAnchorOp") || "eq",
      gridAnchorValue: val("gridAnchorValue") || "ready",
      gridWindowBefore: val("gridWindowBefore"),
      gridWindowAfter: val("gridWindowAfter"),
      gridThumbField: val("gridThumbField"),
      gridTitleField: val("gridTitleField"),
      gridDescriptionField: val("gridDescriptionField"),
      gridSearchColumns: val("gridSearchColumns"),
      gridDisplayFields: val("gridDisplayFields"),
      gridEditableFields: val("gridEditableFields") || "status",
      gridFieldChoices: collectChoicesEditor(),
      gridStatusField: val("gridStatusField") || "status",
      gridStatusColors: collectStatusColorsEditor(),
      gridListPerPage: val("gridListPerPage"),
      panelRefreshSec: val("panelRefreshSec"),
    };
    persistSettings(next);
    loadGridSettings();
  }

  function collectChoicesEditor() {
    const host = document.getElementById("emg-helper-choices-list");
    const out = Object.assign({}, state.settings.fieldChoices || defaultFieldChoices());
    if (!host) return out;
    host.querySelectorAll("[data-choice-field]").forEach(function (card) {
      const key = String(card.getAttribute("data-choice-field") || "").trim();
      if (!key) return;
      const vals = [];
      card.querySelectorAll(".wfh-choice-val").forEach(function (inp) {
        const v = String(inp.value || "").trim();
        if (v) vals.push(v);
      });
      out[key] = vals;
    });
    return out;
  }

  function addChoiceRow(body, value) {
    const row = el("div", "wfh-choice-row");
    const inp = document.createElement("input");
    inp.type = "text";
    inp.className = "fh-input wfh-choice-val";
    inp.value = value || "";
    const del = el("button", "fh-btn fh-btn-ghost fh-btn-xs", t("deleteValue"));
    del.type = "button";
    del.addEventListener("click", function () { row.remove(); });
    row.appendChild(inp);
    row.appendChild(del);
    body.appendChild(row);
  }

  function renderChoicesEditor() {
    const host = document.getElementById("emg-helper-choices-list");
    if (!host) return;
    const prev = Object.assign({}, state.settings.fieldChoices || {}, collectChoicesEditor());
    const fields = parseList(document.getElementById("gridEditableFields") ? document.getElementById("gridEditableFields").value : "")
      || (state.settings.editableFields || []).slice();
    host.innerHTML = "";
    if (!fields.length) {
      host.appendChild(el("p", "fh-muted", t("noEditableFields")));
      return;
    }
    fields.forEach(function (field) {
      const card = el("div", "wfh-choice-card");
      card.setAttribute("data-choice-field", field);
      const tog = el("button", "wfh-choice-toggle", field);
      tog.type = "button";
      const body = el("div", "wfh-choice-body is-hidden");
      const add = el("button", "fh-btn fh-btn-ghost fh-btn-xs", "+ " + t("addValue"));
      add.type = "button";
      add.addEventListener("click", function () { addChoiceRow(body, ""); });
      body.appendChild(add);
      const existing = prev[field] || choicesFor(field);
      existing.forEach(function (v) { addChoiceRow(body, v); });
      tog.addEventListener("click", function () {
        body.classList.toggle("is-hidden");
      });
      card.appendChild(tog);
      card.appendChild(body);
      host.appendChild(card);
    });
  }

  function collectStatusColorsEditor() {
    const host = document.getElementById("emg-helper-status-colors");
    const out = {};
    if (!host) return state.settings.statusColors || defaultStatusColors();
    host.querySelectorAll(".wfh-status-row-edit").forEach(function (row) {
      const key = String((row.querySelector(".wfh-status-key") || {}).value || "").trim();
      const color = String((row.querySelector(".wfh-status-color") || {}).value || "").trim();
      if (!key || !/^#[0-9a-fA-F]{6}$/.test(color)) return;
      out[key] = color.toLowerCase();
    });
    return out;
  }

  function addStatusColorRow(host, key, color) {
    const row = el("div", "wfh-status-row-edit");
    const inp = document.createElement("input");
    inp.type = "text";
    inp.className = "fh-input wfh-status-key";
    inp.placeholder = "ready";
    inp.value = key || "";
    const col = document.createElement("input");
    col.type = "color";
    col.className = "wfh-status-color";
    col.value = color || "#66bb6a";
    const pal = el("div", "wfh-status-palette");
    STATUS_PALETTE.forEach(function (hex) {
      const sw = el("button", "wfh-status-swatch", "");
      sw.type = "button";
      sw.style.background = hex;
      if (hex === col.value) sw.classList.add("is-on");
      sw.addEventListener("click", function () {
        col.value = hex;
        pal.querySelectorAll(".wfh-status-swatch").forEach(function (s) { s.classList.remove("is-on"); });
        sw.classList.add("is-on");
      });
      pal.appendChild(sw);
    });
    const del = el("button", "fh-btn fh-btn-ghost fh-btn-xs", t("deleteValue"));
    del.type = "button";
    del.addEventListener("click", function () { row.remove(); });
    row.appendChild(inp);
    row.appendChild(col);
    row.appendChild(pal);
    row.appendChild(del);
    host.appendChild(row);
  }

  function renderStatusColorsEditor() {
    const host = document.getElementById("emg-helper-status-colors");
    if (!host) return;
    const prev = Object.assign({}, state.settings.statusColors || {}, collectStatusColorsEditor());
    host.innerHTML = "";
    const keys = Object.keys(prev);
    if (!keys.length) {
      addStatusColorRow(host, "ready", "#66bb6a");
      return;
    }
    keys.forEach(function (k) { addStatusColorRow(host, k, prev[k]); });
  }

  function columnKeys() {
    const fromSettings = (state.settings.displayFields || []).map(String).filter(Boolean);
    const fromCols = (state.columns || []).map(function (c) { return String(c.key || ""); }).filter(Boolean);
    const seen = {};
    const out = [];
    function push(k) {
      if (!k || seen[k]) return;
      if (k === "post_id") k = "id";
      if (seen[k]) return;
      seen[k] = true;
      out.push(k);
    }
    push("id");
    fromSettings.forEach(push);
    if (!fromSettings.length) fromCols.forEach(push);
    return out;
  }

  function getScrollParent() {
    return document.getElementById("emg-helper-body");
  }

  function resetBodyScroll() {
    const box = getScrollParent();
    if (box) box.scrollTop = 0;
  }

  function scrollToAnchor() {
    if (!ui || !ui.list) return false;
    const node = ui.list.querySelector(".wfh-anchor-row");
    const box = getScrollParent();
    if (!node || !box) return false;
    if (state.view !== "list") return false;
    const boxRect = box.getBoundingClientRect();
    const nodeRect = node.getBoundingClientRect();
    const delta = (nodeRect.top + nodeRect.height / 2) - (boxRect.top + boxRect.height / 2);
    box.scrollTop = Math.max(0, box.scrollTop + delta);
    return true;
  }

  function tryFocusAnchorOnce() {
    if (state.didFocusAnchor) return;
    if (state.view !== "list") return;
    if (state.anchorIndex < 0) return;
    requestAnimationFrame(function () {
      requestAnimationFrame(function () {
        if (state.didFocusAnchor) return;
        if (state.view !== "list") return;
        if (scrollToAnchor()) state.didFocusAnchor = true;
      });
    });
  }

  function resolveTitleKey() {
    if (state.settings.titleField) return state.settings.titleField;
    const cols = state.columns || [];
    if (cols[0] && cols[0].key) return cols[0].key;
    return "";
  }

  function rowTitle(row) {
    const key = resolveTitleKey();
    const title = key ? cellValue(row, key) : "";
    return title || ("#" + (row.id || ""));
  }

  function rowDescription(row) {
    const key = state.settings.descriptionField || "";
    return key ? cellValue(row, key) : "";
  }

  function thumbEl(url) {
    if (!url) return el("div", "wfh-thumb wfh-thumb-empty", "");
    const box = el("div", "wfh-thumb");
    const img = document.createElement("img");
    img.src = String(url);
    img.alt = "";
    img.loading = "lazy";
    img.referrerPolicy = "no-referrer";
    box.appendChild(img);
    return box;
  }

  function chip(text, kind) {
    return el("span", "fh-chip" + (kind ? " fh-chip-" + kind : ""), text);
  }

  function fileNameFromUrl(url, fallback) {
    try {
      const u = new URL(url, location.href);
      const base = decodeURIComponent((u.pathname.split("/").pop() || "").split("?")[0]);
      if (base && /\.(jpe?g|png|gif|webp|avif|svg)$/i.test(base)) return base;
    } catch (e) {}
    const safe = String(fallback || "image").replace(/[\\/:*?"<>|]+/g, "_").replace(/\s+/g, "-").slice(0, 80);
    return (safe || "image") + ".jpg";
  }

  function saveImageAs(url, filenameHint, btn) {
    if (!url) {
      setStatus(t("noImage"), "err");
      return;
    }
    setStatus(t("savingDlg"), "wait");
    fetch(url, { mode: "cors" })
      .then(function (res) { return res.blob(); })
      .then(function (blob) {
        const name = fileNameFromUrl(url, filenameHint);
        const file = new File([blob], name, { type: blob.type || "image/jpeg" });
        if (navigator.canShare && navigator.canShare({ files: [file] })) {
          return navigator.share({ files: [file], title: filenameHint || name }).then(function () {
            setStatus(t("shared"), "ok");
            markAction(btn, t("shared"));
          });
        }
        const a = document.createElement("a");
        a.href = URL.createObjectURL(blob);
        a.download = name;
        a.click();
        setStatus(t("downloadStarted"), "ok");
        markAction(btn, t("saved"));
        return null;
      })
      .catch(function () {
        copyText(url, btn);
        window.open(url, "_blank");
        setStatus(t("openedImage"), "ok");
      });
  }

  function renderList() {
    if (!ui) return;
    closeStatusMenu();
    const list = ui.list;
    list.innerHTML = "";
    const rows = state.windowRows;
    if (!rows.length) {
      list.appendChild(el("div", "fh-muted", state.anchorIndex < 0
        ? t("noRows")
        : t("emptyWindow")));
      return;
    }
    const thumbKey = state.settings.thumbField;
    const globalFrom = state.anchorIndex >= 0
      ? Math.max(0, state.anchorIndex - (Number(state.settings.windowBefore) || 0))
      : 0;

    rows.forEach(function (row, i) {
      const globalIdx = globalFrom + i;
      const isAnchor = globalIdx === state.anchorIndex;
      const st = statusStyle(row);
      let rowCls = "wfh-post-row";
      if (isAnchor) rowCls += " wfh-anchor-row";
      if (st) rowCls += " wfh-status-row";
      const item = el("div", rowCls);
      if (st) {
        item.style.setProperty("--wfh-status", st.color);
        item.style.setProperty("--wfh-status-bg", hexAlpha(st.color, 0.16));
        item.style.setProperty("--wfh-status-bg2", hexAlpha(st.color, 0.04));
      }
      item.setAttribute("data-row-id", String(row.id || ""));
      item.addEventListener("click", function () { openSelected(row); });

      const left = el("div", "wfh-post-left");
      if (thumbKey) {
        const url = cellValue(row, thumbKey);
        if (url) left.appendChild(thumbEl(url));
      }
      const main = el("div", "wfh-post-main");
      main.appendChild(el("div", "wfh-post-title", rowTitle(row)));
      const desc = rowDescription(row);
      if (desc) {
        main.appendChild(el("div", "wfh-post-desc", desc.length > 120 ? desc.slice(0, 118) + "…" : desc));
      }
      const meta = el("div", "wfh-post-meta");
      meta.appendChild(chip("#" + (row.id || "?"), "id"));
      if (isAnchor) meta.appendChild(chip(t("anchor"), "anchor"));
      const statusOpts = statusOptions();
      if (st || statusOpts.length) {
        const wrap = el("span", "wfh-status-chip-wrap");
        const ch = el("button", "fh-chip fh-chip-status wfh-status-chip", st ? st.value : (cellValue(row, state.settings.statusField || "status") || t("statusPick")));
        ch.type = "button";
        if (st) {
          ch.style.background = st.color;
          ch.style.color = contrastText(st.color);
        }
        ch.title = t("statusPickHint");
        function stopRow(e) { e.stopPropagation(); }
        ch.addEventListener("pointerdown", stopRow);
        ch.addEventListener("touchstart", stopRow, { passive: true });
        ch.addEventListener("click", function (e) {
          e.preventDefault();
          e.stopPropagation();
          if (wrap.classList.contains("is-open")) closeStatusMenu();
          else openStatusMenu(wrap, row);
        });
        wrap.appendChild(ch);
        meta.appendChild(wrap);
      }
      main.appendChild(meta);
      left.appendChild(main);
      item.appendChild(left);

      const actions = el("div", "wfh-post-actions");
      const copyBtn = el("button", "fh-btn fh-btn-ghost fh-btn-xs", t("copy"));
      copyBtn.type = "button";
      copyBtn.addEventListener("click", function (e) {
        e.stopPropagation();
        copyText(buildCopyAll(row), copyBtn);
      });
      actions.appendChild(copyBtn);
      item.appendChild(actions);
      list.appendChild(item);
    });

    if (ui.anchorInfo) {
      const af = state.settings.anchorField + " " + (state.settings.anchorOp || "eq") + " " + state.settings.anchorValue;
      const tbl = state.tableId ? " · grid #" + state.tableId : "";
      ui.anchorInfo.textContent = state.anchorIndex >= 0
        ? t("anchor") + " @" + (state.anchorIndex + 1) + "/" + state.allRows.length + " (" + af + ") · " + t("windowLabel") + " " + rows.length + tbl
        : t("noAnchor") + " (" + af + ") · " + t("showing") + " " + rows.length + tbl;
    }
  }

  function isEditable(key) {
    const resolved = resolveColKey(key);
    return (state.settings.editableFields || []).some(function (f) {
      const fr = resolveColKey(f);
      return f === key || fr === key || fr === resolved || f === resolved;
    });
  }

  function buildCopyAll(row) {
    const fields = columnKeys();
    const lines = [];
    fields.forEach(function (key) {
      if (key === "id") {
        lines.push("id: " + (row.id || ""));
      } else {
        lines.push(key + ": " + cellValue(row, key));
      }
    });
    return lines.join("\n");
  }

  function renderFields() {
    if (!ui || !state.selected) return;
    const wrap = ui.fields;
    wrap.innerHTML = "";
    const row = state.selected;

    const head = el("div", "wfh-detail-head");
    const back = el("button", "fh-btn fh-btn-ghost", t("list"));
    back.type = "button";
    back.addEventListener("click", function () {
      state.view = "list";
      state.selected = null;
      syncView();
      loadPosts(false);
    });
    head.appendChild(back);
    head.appendChild(el("div", "wfh-detail-title", rowTitle(row)));
    const copyAll = el("button", "fh-btn fh-btn-primary fh-btn-xs", t("copyAll"));
    copyAll.type = "button";
    copyAll.addEventListener("click", function () { copyText(buildCopyAll(row), copyAll); });
    head.appendChild(copyAll);
    wrap.appendChild(head);

    const thumbKey = state.settings.thumbField;
    if (thumbKey) {
      const url = cellValue(row, thumbKey);
      const thumbBox = el("div", "wfh-detail-thumb");
      const lab = el("div", "wfh-field-label", t("featured") + " (" + thumbKey + ")");
      const copyFeat = el("button", "fh-btn fh-btn-ghost fh-btn-xs", t("copy"));
      copyFeat.type = "button";
      copyFeat.addEventListener("click", function (e) {
        e.stopPropagation();
        copyText(url || "", copyFeat);
      });
      lab.appendChild(copyFeat);
      thumbBox.appendChild(lab);
      if (url) {
        const frame = el("div", "wfh-detail-thumb-frame");
        const img = document.createElement("img");
        img.src = url;
        img.alt = "";
        img.referrerPolicy = "no-referrer";
        frame.appendChild(img);
        const saveAs = el("button", "fh-btn fh-btn-primary fh-btn-xs wfh-thumb-save", t("save"));
        saveAs.type = "button";
        saveAs.addEventListener("click", function (e) {
          e.stopPropagation();
          saveImageAs(url, rowTitle(row), saveAs);
        });
        frame.appendChild(saveAs);
        thumbBox.appendChild(frame);
      }
      wrap.appendChild(thumbBox);
    }

    columnKeys().forEach(function (key) {
      const block = el("div", "wfh-field");
      const label = el("div", "wfh-field-label", key);
      const actions = el("div", "wfh-field-actions");
      const copyBtn = el("button", "fh-btn fh-btn-ghost fh-btn-xs", t("copy"));
      copyBtn.type = "button";
      const val = key === "id" ? String(row.id || "") : cellValue(row, key);
      copyBtn.addEventListener("click", function () { copyText(val, copyBtn); });
      actions.appendChild(copyBtn);
      label.appendChild(actions);
      block.appendChild(label);

      if (key !== "id" && isEditable(key)) {
        const combo = el("div", "wfh-edit-combo");
        const input = document.createElement("input");
        input.type = "text";
        input.className = "fh-input wfh-edit-input";
        input.placeholder = t("customValue");
        input.value = val;
        combo.appendChild(input);
        const bar = el("div", "wfh-edit-bar");
        const saveBtn = el("button", "fh-btn fh-btn-primary fh-btn-xs wfh-edit-save", t("save"));
        saveBtn.type = "button";
        bar.appendChild(saveBtn);
        const presets = choicesFor(key);
        const rowPresets = el("div", "wfh-edit-presets");
        function syncPresetActive() {
          const cur = String(input.value || "");
          rowPresets.querySelectorAll(".fh-chip").forEach(function (c) {
            c.classList.toggle("fh-chip-active", c.getAttribute("data-choice") === cur);
          });
        }
        presets.forEach(function (p) {
          const chip = el("button", "fh-chip", p);
          chip.type = "button";
          chip.setAttribute("data-choice", p);
          chip.addEventListener("click", function () {
            input.value = p;
            syncPresetActive();
          });
          rowPresets.appendChild(chip);
        });
        bar.appendChild(rowPresets);
        combo.appendChild(bar);
        syncPresetActive();
        input.addEventListener("input", syncPresetActive);
        input.addEventListener("change", syncPresetActive);
        saveBtn.addEventListener("click", function () {
          setStatus(t("saving"), "wait");
          const colKey = resolveColKey(key);
          request("cells", "POST", {
            grid_id: Number(state.tableId),
            patches: [{ row_id: row.id, cells: (function () {
              const cells = {};
              cells[colKey] = { v: input.value };
              return cells;
            })() }],
          }).then(function (saved) {
            const rows = Array.isArray(saved.rows) ? saved.rows : [];
            if (rows[0]) {
              state.selected = Object.assign({}, row, rows[0]);
            } else {
              if (!state.selected.cells) state.selected.cells = {};
              state.selected.cells[colKey] = { v: input.value };
            }
            const id = Number(row.id);
            state.allRows = state.allRows.map(function (r) {
              return Number(r.id) === id ? Object.assign({}, r, state.selected) : r;
            });
            state.windowRows = computeWindow(state.allRows);
            setStatus(t("saved") + " " + key, "ok");
            renderFields();
          }).catch(function (e) {
            setStatus(e.message, "err");
          });
        });
        block.appendChild(combo);
      } else {
        block.appendChild(el("div", "wfh-field-text", val || "—"));
      }
      wrap.appendChild(block);
    });
  }

  function syncView() {
    if (!ui) return;
    const listMode = state.view !== "post";
    ui.picker.style.display = listMode ? "block" : "none";
    ui.fields.style.display = listMode ? "none" : "block";
  }

  function openSelected(row) {
    state.selected = row;
    state.view = "post";
    syncView();
    resetBodyScroll();
    renderFields();
    setStatus(t("row") + " #" + row.id, "ok");
  }

  function resolveTable() {
    return request("grids", "GET").then(function (res) {
      const grids = Array.isArray(res.grids) ? res.grids : [];
      const tables = grids.map(function (g) {
        return {
          id: String(g.id),
          name: String(g.name || g.slug || g.id),
        };
      });
      state.tables = tables;
      if (!ui || !ui.tableSelect) return;
      const sel = ui.tableSelect;
      sel.innerHTML = "";
      if (!tables.length) {
        sel.appendChild(new Option(t("noGridsOption"), ""));
        sel.disabled = true;
      } else if (tables.length === 1) {
        sel.appendChild(new Option(tables[0].name, tables[0].id));
        sel.value = tables[0].id;
        sel.disabled = true;
        state.tableId = tables[0].id;
        persistSettings({ gridSelectedTable: state.tableId });
      } else {
        sel.disabled = false;
        tables.forEach(function (t) { sel.appendChild(new Option(t.name, t.id)); });
        const exists = tables.some(function (t) { return t.id === state.tableId; });
        if (exists) {
          sel.value = state.tableId;
        } else {
          sel.value = tables[0].id;
          state.tableId = tables[0].id;
          persistSettings({ gridSelectedTable: state.tableId });
        }
      }
      if (ui.tableWrap) ui.tableWrap.style.display = tables.length === 0 ? "none" : "block";
    });
  }

  function loadPosts(quiet) {
    const token = ++state.loadToken;
    if (!quiet) setStatus(t("loading"), "wait");
    loadGridSettings();
    return resolveTable().then(function () {
      if (!state.tableId) {
        setStatus(t("noGrids"), "err");
        state.allRows = [];
        state.windowRows = [];
        renderList();
        return;
      }
      const search = state.query.search;
      const payload = search
        ? request("filter", "POST", {
            grid_id: Number(state.tableId),
            op: "contains",
            value: search,
            offset: 0,
            limit: state.settings.listPerPage,
            column: (state.settings.searchColumns || []).length === 1 ? state.settings.searchColumns[0] : undefined,
          })
        : request("grids/get", "POST", {
            grid_id: Number(state.tableId),
            offset: 0,
            limit: state.settings.listPerPage,
          });
      return payload.then(function (res) {
        if (token !== state.loadToken) return;
        state.columns = Array.isArray(res.columns) ? res.columns : [];
        const rows = Array.isArray(res.rows) ? res.rows : [];
        state.allRows = rows;
        state.total = res.total_rows != null ? Number(res.total_rows) : rows.length;
        state.windowRows = computeWindow(rows);
        if (state.view === "list") {
          renderList();
          tryFocusAnchorOnce();
        } else if (state.selected) {
          const id = Number(state.selected.id);
          const fresh = rows.find(function (r) { return Number(r.id) === id; });
          if (fresh) state.selected = fresh;
          renderFields();
        }
        setStatus(t("loaded") + " " + rows.length + (state.total > rows.length ? " / " + state.total : "") + " · grid #" + state.tableId, "ok");
      });
    }).catch(function (e) {
      if (token !== state.loadToken) return;
      setStatus(e.message, "err");
    });
  }

  function stopPoll() {
    if (state.pollTimer) {
      clearInterval(state.pollTimer);
      state.pollTimer = null;
    }
  }

  function startPoll() {
    stopPoll();
    const sec = state.refreshSec;
    if (sec <= 0) return;
    state.pollTimer = setInterval(function () { loadPosts(true); }, sec * 1000);
  }

  function toggleSettings(on) {
    const panel = document.getElementById("emg-helper-settings");
    const body = document.getElementById("emg-helper-body");
    const btn = document.getElementById("emg-helper-settings-btn");
    const show = on === true || (on !== false && panel && panel.hidden);
    if (!panel || !body) return;
    panel.hidden = !show;
    panel.classList.toggle("is-hidden", !show);
    body.style.display = show ? "none" : "";
    if (btn) btn.classList.toggle("fh-icon-on", show);
    if (show) fillSettingsForm();
  }

  function buildUI(body) {
    body.innerHTML = "";
    const root = el("div", "wfh-root");
    const status = el("div", "wfh-status fh-muted", "");
    root.appendChild(status);

    const picker = el("div", "fh-picker-dropdown");
    const tableWrap = el("div", "wfh-table-wrap");
    tableWrap.appendChild(el("div", "wfh-field-label", t("table")));
    const tableSelect = document.createElement("select");
    tableSelect.className = "fh-select";
    tableWrap.appendChild(tableSelect);
    picker.appendChild(tableWrap);

    const filters = el("div", "wfh-filters");
    const search = document.createElement("input");
    search.className = "fh-input";
    search.type = "search";
    search.placeholder = t("search");
    search.value = state.query.search || "";

    const row2 = el("div", "wfh-filters-row");
    const reloadBtn = el("button", "fh-btn fh-btn-primary fh-btn-xs", t("reload"));
    reloadBtn.type = "button";
    row2.appendChild(reloadBtn);
    filters.appendChild(search);
    filters.appendChild(row2);
    picker.appendChild(filters);

    const anchorInfo = el("div", "fh-muted wfh-anchor-info", "");
    picker.appendChild(anchorInfo);
    const list = el("div", "wfh-list");
    picker.appendChild(list);

    const fields = el("div", "wfh-fields");
    fields.style.display = "none";

    root.appendChild(picker);
    root.appendChild(fields);
    body.appendChild(root);

    ui = {
      status: status,
      picker: picker,
      fields: fields,
      list: list,
      search: search,
      anchorInfo: anchorInfo,
      tableSelect: tableSelect,
      tableWrap: tableWrap,
    };

    let searchTimer = null;
    search.addEventListener("input", function () {
      clearTimeout(searchTimer);
      searchTimer = setTimeout(function () {
        state.query.search = search.value.trim();
        loadPosts(false);
      }, 400);
    });
    reloadBtn.addEventListener("click", function () { loadPosts(false); });
    tableSelect.addEventListener("change", function () {
      state.tableId = tableSelect.value;
      persistSettings({ gridSelectedTable: state.tableId });
      state.view = "list";
      state.selected = null;
      state.didFocusAnchor = false;
      syncView();
      loadPosts(false);
    });

    state.didFocusAnchor = false;
    loadPosts(false).then(function () { startPoll(); });
  }

  function boot() {
    const body = document.getElementById("emg-helper-body");
    if (!body) return;
    loadGridSettings();
    buildUI(body);
    document.addEventListener("click", function (e) {
      if (e.target && e.target.closest && e.target.closest(".wfh-status-chip-wrap, .wfh-status-menu")) return;
      closeStatusMenu();
    });
    const reload = document.getElementById("emg-helper-reload");
    if (reload) {
      reload.addEventListener("click", function () {
        toggleSettings(false);
        loadPosts(false);
      });
    }
    const setBtn = document.getElementById("emg-helper-settings-btn");
    if (setBtn) {
      setBtn.addEventListener("click", function () { toggleSettings(); });
    }
    const edFields = document.getElementById("gridEditableFields");
    if (edFields) {
      edFields.addEventListener("input", function () { renderChoicesEditor(); });
    }
    const addStatus = document.getElementById("emg-helper-status-add");
    if (addStatus) {
      addStatus.addEventListener("click", function () {
        const host = document.getElementById("emg-helper-status-colors");
        if (!host) return;
        const used = [];
        host.querySelectorAll(".wfh-status-color").forEach(function (inp) { used.push(inp.value); });
        addStatusColorRow(host, "", nextStatusColor(used));
      });
    }
    const saveBtn = document.getElementById("emg-helper-settings-save");
    if (saveBtn) {
      saveBtn.addEventListener("click", function () {
        readSettingsForm();
        toggleSettings(false);
        state.didFocusAnchor = false;
        loadPosts(false).then(function () { startPoll(); });
      });
    }
    if (cfg.swUrl && cfg.appUrl && String(cfg.appUrl).indexOf("/emg-app") >= 0 && "serviceWorker" in navigator) {
      navigator.serviceWorker.register(cfg.swUrl, { scope: cfg.appUrl }).catch(function () {});
    }
  }

  boot();
})();
