(function () {
  const cfg = window.EMG_HELPER || {};
  const apiRoot = String(cfg.root || "");
  const SETTINGS_KEY = "emg_helper_settings";

  function throwError(message) {
    throw new Error(message || "Request failed");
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
        throwError("Session expired");
      }
      return res.json().then(function (data) {
        if (!data || data.success === false) {
          throwError((data && (data.error || data.message)) || "Request failed");
        }
        return data;
      });
    });
  }

  function markCopied(btn) {
    if (!btn) return;
    const prev = btn.getAttribute("data-copy-label") || btn.textContent;
    btn.setAttribute("data-copy-label", prev);
    btn.textContent = "Copied";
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
      setStatus("Copied", "ok");
    }).catch(function () {
      const ta = document.createElement("textarea");
      ta.value = value;
      ta.style.cssText = "position:fixed;left:-9999px";
      document.body.appendChild(ta);
      ta.select();
      document.execCommand("copy");
      ta.remove();
      markCopied(btn);
      setStatus("Copied", "ok");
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
      anchorField: "done",
      anchorOp: "eq",
      anchorValue: "1",
      windowBefore: 5,
      windowAfter: 5,
      thumbField: "",
      titleField: "",
      descriptionField: "",
      displayFields: [],
      searchColumns: [],
      listPerPage: 500,
      editableFields: [],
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

  function cellValue(row, key) {
    if (!row || !key) return "";
    if (row.cells && row.cells[key]) {
      const c = row.cells[key];
      if (c && typeof c === "object") return c.v != null ? String(c.v) : "";
      return String(c);
    }
    if (Object.prototype.hasOwnProperty.call(row, key)) {
      const v = row[key];
      return v == null ? "" : String(v);
    }
    return "";
  }

  function matchesAnchor(row) {
    const s = state.settings;
    const val = cellValue(row, s.anchorField).trim();
    const target = String(s.anchorValue || "").trim();
    const op = s.anchorOp || "eq";
    if (op === "eq") return val === target;
    if (op === "neq") return val !== target;
    if (op === "contains") return val.toLowerCase().indexOf(target.toLowerCase()) >= 0;
    if (op === "empty") return val === "";
    if (op === "notempty") return val !== "";
    return val === target;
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
    setVal("gridListPerPage", state.settings.listPerPage);
    setVal("panelRefreshSec", state.refreshSec);
  }

  function readSettingsForm() {
    function val(id) {
      const n = document.getElementById(id);
      return n ? n.value : "";
    }
    const next = {
      gridAnchorField: val("gridAnchorField") || "done",
      gridAnchorOp: val("gridAnchorOp") || "eq",
      gridAnchorValue: val("gridAnchorValue"),
      gridWindowBefore: val("gridWindowBefore"),
      gridWindowAfter: val("gridWindowAfter"),
      gridThumbField: val("gridThumbField"),
      gridTitleField: val("gridTitleField"),
      gridDescriptionField: val("gridDescriptionField"),
      gridSearchColumns: val("gridSearchColumns"),
      gridDisplayFields: val("gridDisplayFields"),
      gridEditableFields: val("gridEditableFields"),
      gridListPerPage: val("gridListPerPage"),
      panelRefreshSec: val("panelRefreshSec"),
    };
    persistSettings(next);
    loadGridSettings();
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
    fromCols.forEach(push);
    return out;
  }

  function isDoneRow(row) {
    const v = cellValue(row, "done").trim().toLowerCase();
    return v === "1" || v === "true" || v === "yes" || v === "done";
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
    const t = key ? cellValue(row, key) : "";
    return t || ("#" + (row.id || ""));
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
      setStatus("No image URL", "err");
      return;
    }
    setStatus("Save…", "wait");
    fetch(url, { mode: "cors" })
      .then(function (res) { return res.blob(); })
      .then(function (blob) {
        const name = fileNameFromUrl(url, filenameHint);
        const file = new File([blob], name, { type: blob.type || "image/jpeg" });
        if (navigator.canShare && navigator.canShare({ files: [file] })) {
          return navigator.share({ files: [file], title: filenameHint || name }).then(function () {
            setStatus("Shared", "ok");
            markAction(btn, "Shared");
          });
        }
        const a = document.createElement("a");
        a.href = URL.createObjectURL(blob);
        a.download = name;
        a.click();
        setStatus("Download started", "ok");
        markAction(btn, "Saved");
        return null;
      })
      .catch(function () {
        copyText(url, btn);
        window.open(url, "_blank");
        setStatus("Opened image · URL copied", "ok");
      });
  }

  function renderList() {
    if (!ui) return;
    const list = ui.list;
    list.innerHTML = "";
    const rows = state.windowRows;
    if (!rows.length) {
      list.appendChild(el("div", "fh-muted", state.anchorIndex < 0
        ? "Нет строк или якорь не найден."
        : "Пустое окно."));
      return;
    }
    const thumbKey = state.settings.thumbField;
    const globalFrom = state.anchorIndex >= 0
      ? Math.max(0, state.anchorIndex - (Number(state.settings.windowBefore) || 0))
      : 0;

    rows.forEach(function (row, i) {
      const globalIdx = globalFrom + i;
      const isAnchor = globalIdx === state.anchorIndex;
      const doneOn = isDoneRow(row);
      let rowCls = "wfh-post-row";
      if (isAnchor) rowCls += " wfh-anchor-row";
      if (doneOn) rowCls += " wfh-done-row";
      const item = el("div", rowCls);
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
      if (isAnchor) meta.appendChild(chip("anchor", "anchor"));
      if (doneOn) meta.appendChild(chip("done", "done"));
      main.appendChild(meta);
      left.appendChild(main);
      item.appendChild(left);

      const actions = el("div", "wfh-post-actions");
      const copyBtn = el("button", "fh-btn fh-btn-ghost fh-btn-xs", "Copy");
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
        ? "Anchor @" + (state.anchorIndex + 1) + "/" + state.allRows.length + " (" + af + ") · window " + rows.length + tbl
        : "No anchor (" + af + ") · showing " + rows.length + tbl;
    }
  }

  function isEditable(key) {
    return (state.settings.editableFields || []).indexOf(key) >= 0;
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
    const back = el("button", "fh-btn fh-btn-ghost", "← List");
    back.type = "button";
    back.addEventListener("click", function () {
      state.view = "list";
      state.selected = null;
      syncView();
      loadPosts(false);
    });
    head.appendChild(back);
    head.appendChild(el("div", "wfh-detail-title", rowTitle(row)));
    const copyAll = el("button", "fh-btn fh-btn-primary fh-btn-xs", "Copy all");
    copyAll.type = "button";
    copyAll.addEventListener("click", function () { copyText(buildCopyAll(row), copyAll); });
    head.appendChild(copyAll);
    wrap.appendChild(head);

    const thumbKey = state.settings.thumbField;
    if (thumbKey) {
      const url = cellValue(row, thumbKey);
      const t = el("div", "wfh-detail-thumb");
      const lab = el("div", "wfh-field-label", "featured (" + thumbKey + ")");
      const copyFeat = el("button", "fh-btn fh-btn-ghost fh-btn-xs", "Copy");
      copyFeat.type = "button";
      copyFeat.addEventListener("click", function (e) {
        e.stopPropagation();
        copyText(url || "", copyFeat);
      });
      lab.appendChild(copyFeat);
      t.appendChild(lab);
      if (url) {
        const frame = el("div", "wfh-detail-thumb-frame");
        const img = document.createElement("img");
        img.src = url;
        img.alt = "";
        img.referrerPolicy = "no-referrer";
        frame.appendChild(img);
        const saveAs = el("button", "fh-btn fh-btn-primary fh-btn-xs wfh-thumb-save", "Save");
        saveAs.type = "button";
        saveAs.addEventListener("click", function (e) {
          e.stopPropagation();
          saveImageAs(url, rowTitle(row), saveAs);
        });
        frame.appendChild(saveAs);
        t.appendChild(frame);
      }
      wrap.appendChild(t);
    }

    columnKeys().forEach(function (key) {
      const block = el("div", "wfh-field");
      const label = el("div", "wfh-field-label", key);
      const actions = el("div", "wfh-field-actions");
      const copyBtn = el("button", "fh-btn fh-btn-ghost fh-btn-xs", "Copy");
      copyBtn.type = "button";
      const val = key === "id" ? String(row.id || "") : cellValue(row, key);
      copyBtn.addEventListener("click", function () { copyText(val, copyBtn); });
      actions.appendChild(copyBtn);
      label.appendChild(actions);
      block.appendChild(label);

      if (key !== "id" && isEditable(key)) {
        const input = document.createElement("textarea");
        input.className = "fh-input wfh-edit-input";
        input.rows = Math.min(6, Math.max(1, (val.match(/\n/g) || []).length + 1));
        input.value = val;
        const saveRow = el("div", "wfh-extra-actions");
        const saveBtn = el("button", "fh-btn fh-btn-primary fh-btn-xs", "Save");
        saveBtn.type = "button";
        saveBtn.addEventListener("click", function () {
          setStatus("Saving…", "wait");
          const body = {};
          body[key] = input.value;
          request("cells", "POST", {
            grid_id: Number(state.tableId),
            patches: [{ row_id: row.id, cells: (function () {
              const cells = {};
              cells[key] = { v: input.value };
              return cells;
            })() }],
          }).then(function (saved) {
            const rows = Array.isArray(saved.rows) ? saved.rows : [];
            if (rows[0]) {
              state.selected = Object.assign({}, row, rows[0]);
            } else {
              if (!state.selected.cells) state.selected.cells = {};
              state.selected.cells[key] = { v: input.value };
            }
            const id = Number(row.id);
            state.allRows = state.allRows.map(function (r) {
              return Number(r.id) === id ? Object.assign({}, r, state.selected) : r;
            });
            state.windowRows = computeWindow(state.allRows);
            setStatus("Saved " + key, "ok");
            renderFields();
          }).catch(function (e) {
            setStatus(e.message, "err");
          });
        });
        saveRow.appendChild(saveBtn);
        block.appendChild(input);
        block.appendChild(saveRow);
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
    setStatus("Row #" + row.id, "ok");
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
        sel.appendChild(new Option("— no grids —", ""));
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
    if (!quiet) setStatus("Loading…", "wait");
    loadGridSettings();
    return resolveTable().then(function () {
      if (!state.tableId) {
        setStatus("Нет гридов", "err");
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
        const merged = columnKeys();
        if (merged.join(",") !== (state.settings.displayFields || []).join(",")) {
          state.settings.displayFields = merged;
          persistSettings({ gridDisplayFields: merged.join(", ") });
        }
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
        setStatus("Loaded " + rows.length + (state.total > rows.length ? " / " + state.total : "") + " · grid #" + state.tableId, "ok");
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
    tableWrap.appendChild(el("div", "wfh-field-label", "Таблица (grid)"));
    const tableSelect = document.createElement("select");
    tableSelect.className = "fh-select";
    tableWrap.appendChild(tableSelect);
    picker.appendChild(tableWrap);

    const filters = el("div", "wfh-filters");
    const search = document.createElement("input");
    search.className = "fh-input";
    search.type = "search";
    search.placeholder = "Поиск…";
    search.value = state.query.search || "";

    const row2 = el("div", "wfh-filters-row");
    const reloadBtn = el("button", "fh-btn fh-btn-primary fh-btn-xs", "Reload");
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
