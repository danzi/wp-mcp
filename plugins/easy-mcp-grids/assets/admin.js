(function () {
  const root = window.EMG || {};
  const apiRoot = String(root.root || "");
  const nonce = String(root.nonce || "");
  const PALETTE_KEY = "emg_palette";
  const PALETTE_KEYS = { bg: "emg_palette_bg", fg: "emg_palette_fg" };
  const LAST_GRID_KEY = "emg_last_grid_id";
  const ZOOM_KEY = "emg_sheet_zoom";
  const ZOOM_MIN = 0.6;
  const ZOOM_MAX = 1.8;
  const ZOOM_STEP = 0.1;
  let sheetZoom = 1;
  let grids = [];
  let sheet = null;
  let activeId = 0;
  let selected = { rowId: 0, key: "" };
  let selectedRows = {};
  let selectedCells = {};
  let anchor = { rowId: 0, key: "" };
  let anchorRowId = 0;
  let selectMode = "cell";
  let pointerSelecting = false;
  let cellEdit = null;
  let resizing = null;
  let history = [];
  let histIndex = -1;
  let savedIndex = 0;
  let nextTempId = -1;
  let paintOn = false;
  let paintSticky = false;
  let paintStyle = { bg: "", color: "", bold: false };
  const filter = { key: "", op: "contains", value: "" };
  let clip = null;
  let colPopIdx = -1;
  let colorPopField = "";
  let colorPopHsv = { h: 0, s: 0, v: 1 };
  let colorDrag = "";

  function $(id) {
    return document.getElementById(id);
  }

  function on(id, ev, fn) {
    const node = $(id);
    if (node) node.addEventListener(ev, fn);
  }

  function status(text, kind) {
    const node = $("emg-status");
    if (!node) return;
    node.textContent = text || "";
    node.className = "emg-status" + (kind ? " is-" + kind : "");
  }

  function spin(id, on) {
    const node = $(id);
    if (!node) return;
    node.classList.toggle("is-busy", !!on);
    node.disabled = !!on;
  }

  function request(path, method, body) {
    const headers = { "X-WP-Nonce": nonce };
    const opts = { method: method || "GET", headers: headers, credentials: "same-origin" };
    if (body) {
      headers["Content-Type"] = "application/json";
      opts.body = JSON.stringify(body);
    }
    return fetch(apiRoot + path, opts).then(function (res) {
      return res.json().then(function (data) {
        if (!data || data.success === false) {
          throw new Error((data && data.error) || "Request failed");
        }
        return data;
      });
    });
  }

  function isDirty() {
    return !!sheet && histIndex !== savedIndex;
  }

  function cloneState() {
    return JSON.parse(
      JSON.stringify({
        name: sheet.grid.name,
        columns: sheet.columns,
        rows: sheet.rows,
      })
    );
  }

  function applyState(state) {
    sheet.grid.name = state.name;
    sheet.columns = JSON.parse(JSON.stringify(state.columns));
    sheet.rows = JSON.parse(JSON.stringify(state.rows));
    $("emg-rename").value = sheet.grid.name;
    renderList();
    renderSheet();
  }

  function resetHistory() {
    history = [cloneState()];
    histIndex = 0;
    savedIndex = 0;
    syncHistoryUi();
  }

  function commit(mutator) {
    if (!sheet) return;
    history = history.slice(0, histIndex + 1);
    mutator();
    history.push(cloneState());
    if (history.length > 80) {
      const drop = history.length - 80;
      history = history.slice(drop);
      savedIndex -= drop;
      if (savedIndex < -1) savedIndex = -1;
    }
    histIndex = history.length - 1;
    syncHistoryUi();
  }

  function undo() {
    if (histIndex <= 0) return;
    histIndex -= 1;
    applyState(history[histIndex]);
    syncHistoryUi();
  }

  function redo() {
    if (histIndex >= history.length - 1) return;
    histIndex += 1;
    applyState(history[histIndex]);
    syncHistoryUi();
  }

  function syncHistoryUi() {
    const dirty = isDirty();
    const save = $("emg-save");
    const label = $("emg-saved-label");
    if (save) {
      save.disabled = !sheet || !dirty;
      save.classList.toggle("emg-save-needs-attention", !!dirty);
      save.title = dirty ? "Unsaved changes" : "";
    }
    if (label) label.setAttribute("aria-hidden", dirty ? "false" : "true");
    const undoBtn = $("emg-undo");
    const redoBtn = $("emg-redo");
    if (undoBtn) undoBtn.disabled = !sheet || histIndex <= 0;
    if (redoBtn) redoBtn.disabled = !sheet || histIndex >= history.length - 1;
    document.title = dirty ? "* Grids" : document.title.replace(/^\* /, "");
  }

  function confirmLeave() {
    if (!isDirty()) return Promise.resolve(true);
    if (!window.confirm("Unsaved changes. Save them now?")) {
      return Promise.resolve(false);
    }
    return saveSheet().then(function () {
      return true;
    });
  }

  function saveSheet() {
    if (!sheet) return Promise.resolve();
    spin("emg-save", true);
    return request("grids/save", "POST", {
      grid_id: sheet.grid.id,
      name: sheet.grid.name,
      columns: sheet.columns,
      rows: sheet.rows,
    })
      .then(function (res) {
        if (res.grid) {
          sheet.grid.id = res.grid.id;
          sheet.grid.name = res.grid.name;
          sheet.grid.slug = res.grid.slug;
          sheet.grid.updated_at = res.grid.updated_at;
        }
        if ($("emg-rename")) $("emg-rename").value = sheet.grid.name;
        history[histIndex] = cloneState();
        savedIndex = histIndex;
        renderList();
        loadList();
        syncHistoryUi();
        status("Saved.", "ok");
      })
      .catch(function (err) {
        status(err.message, "err");
        throw err;
      })
      .then(function () {
        spin("emg-save", false);
      });
  }

  function paletteStorageKey(field) {
    return PALETTE_KEYS[field] || PALETTE_KEYS.bg;
  }

  function parsePalette(raw) {
    try {
      const list = raw ? JSON.parse(raw) : [];
      return Array.isArray(list) ? list.filter(function (c) { return /^#[0-9a-fA-F]{6}$/.test(c); }) : [];
    } catch (e) {
      return [];
    }
  }

  function loadPalette(field) {
    const key = paletteStorageKey(field || colorPopField || "bg");
    let list = parsePalette(window.localStorage.getItem(key));
    if (!list.length) {
      const legacy = parsePalette(window.localStorage.getItem(PALETTE_KEY));
      if (legacy.length) list = legacy.slice();
    }
    return list;
  }

  function rememberColor(color, field) {
    const which = field || colorPopField || "bg";
    const hex = String(color || "").toLowerCase();
    if (!hex) return;
    if (which === "bg" && hex === "#ffffff") return;
    if (which === "fg" && hex === "#1d2327") return;
    let list = loadPalette(which).filter(function (c) {
      return c !== hex;
    });
    list.unshift(hex);
    list = list.slice(0, 12);
    window.localStorage.setItem(paletteStorageKey(which), JSON.stringify(list));
    renderPalette();
  }

  function renderPalette() {
    const node = $("emg-palette");
    if (!node) return;
    node.innerHTML = "";
    const curInp = $(colorPopField === "fg" ? "emg-fg" : "emg-bg");
    const current = curInp && curInp.value ? String(curInp.value).toLowerCase() : "";
    loadPalette(colorPopField || "bg").forEach(function (color) {
      const btn = document.createElement("button");
      btn.type = "button";
      btn.className = "emg-swatch" + (color.toLowerCase() === current ? " is-on" : "");
      btn.style.background = color;
      btn.title = color;
      btn.addEventListener("click", function (ev) {
        ev.preventDefault();
        ev.stopPropagation();
        pickColorPop(color, false);
      });
      node.appendChild(btn);
    });
  }

  function bindPaletteSwipe() {
    const node = $("emg-palette");
    if (!node || node.dataset.swipeBound === "1") return;
    node.dataset.swipeBound = "1";
    let dragging = false;
    let moved = false;
    let startX = 0;
    let startScroll = 0;
    node.addEventListener("pointerdown", function (ev) {
      if (ev.button && ev.button !== 0) return;
      dragging = true;
      moved = false;
      startX = ev.clientX;
      startScroll = node.scrollLeft;
    });
    node.addEventListener("pointermove", function (ev) {
      if (!dragging) return;
      const dx = ev.clientX - startX;
      if (Math.abs(dx) <= 6) return;
      if (!moved) {
        moved = true;
        node.classList.add("is-swiping");
        try {
          node.setPointerCapture(ev.pointerId);
        } catch (e) {}
      }
      node.scrollLeft = startScroll - dx;
    });
    function endDrag(ev) {
      const wasMoved = moved;
      dragging = false;
      moved = false;
      node.classList.remove("is-swiping");
      if (ev && ev.pointerId != null) {
        try {
          node.releasePointerCapture(ev.pointerId);
        } catch (e) {}
      }
      if (wasMoved || !ev || ev.type === "pointercancel") return;
      const sw = ev.target && ev.target.closest ? ev.target.closest(".emg-swatch") : null;
      if (!sw || !sheet) return;
      const color = String(sw.title || "").toLowerCase();
      if (/^#[0-9a-f]{6}$/.test(color)) pickColorPop(color, false);
    }
    node.addEventListener("pointerup", endDrag);
    node.addEventListener("pointercancel", endDrag);
    node.addEventListener(
      "wheel",
      function (ev) {
        if (node.scrollWidth <= node.clientWidth) return;
        const delta = ev.deltaX !== 0 ? ev.deltaX : ev.deltaY;
        if (!delta) return;
        ev.preventDefault();
        node.scrollLeft += delta;
      },
      { passive: false }
    );
  }

  function cellOf(row, key) {
    const cells = row && row.cells ? row.cells : {};
    const cur = cells[key] || {};
    return {
      v: cur.v == null ? "" : String(cur.v),
      bg: cur.bg || "",
      color: cur.color || "",
      bold: !!cur.bold,
    };
  }

  function setCell(row, key, part) {
    if (!row.cells) row.cells = {};
    const next = Object.assign(cellOf(row, key), part);
    row.cells[key] = next;
    return next;
  }

  function selectedIdList() {
    return Object.keys(selectedRows)
      .map(function (id) {
        return Number(id);
      })
      .filter(function (id) {
        return id !== 0 && selectedRows[id];
      });
  }

  function cellSelKey(rowId, key) {
    return String(rowId) + "|" + String(key);
  }

  function parseSelKey(raw) {
    const i = String(raw).indexOf("|");
    if (i < 0) return null;
    return { rowId: Number(raw.slice(0, i)), key: raw.slice(i + 1) };
  }

  function markCell(rowId, key, on) {
    const k = cellSelKey(rowId, key);
    if (on) selectedCells[k] = true;
    else delete selectedCells[k];
  }

  function rebuildRowsFromCells() {
    selectedRows = {};
    Object.keys(selectedCells).forEach(function (raw) {
      const parsed = parseSelKey(raw);
      if (parsed && parsed.rowId) selectedRows[parsed.rowId] = true;
    });
  }

  function clearSelection() {
    selectedCells = {};
    selectedRows = {};
  }

  function selectSingleCell(row, key) {
    clearSelection();
    markCell(row.id, key, true);
    selectedRows[row.id] = true;
    selected = { rowId: row.id, key: key };
    anchor = { rowId: row.id, key: key };
    anchorRowId = row.id;
    selectMode = "cell";
  }

  function selectCellRange(toRow, toKey) {
    if (!sheet || !anchor.rowId || !anchor.key) {
      selectSingleCell(toRow, toKey);
      return;
    }
    const vis = visibleRows();
    const keys = (sheet.columns || []).map(function (c) {
      return c.key;
    });
    const r0 = vis.findIndex(function (r) {
      return r.id === anchor.rowId;
    });
    const r1 = vis.findIndex(function (r) {
      return r.id === toRow.id;
    });
    const c0 = keys.indexOf(anchor.key);
    const c1 = keys.indexOf(toKey);
    if (r0 < 0 || r1 < 0 || c0 < 0 || c1 < 0) {
      selectSingleCell(toRow, toKey);
      return;
    }
    const rs = Math.min(r0, r1);
    const re = Math.max(r0, r1);
    const cs = Math.min(c0, c1);
    const ce = Math.max(c0, c1);
    selectedCells = {};
    selectedRows = {};
    for (let r = rs; r <= re; r++) {
      selectedRows[vis[r].id] = true;
      for (let c = cs; c <= ce; c++) {
        markCell(vis[r].id, keys[c], true);
      }
    }
    selected = { rowId: toRow.id, key: toKey };
    selectMode = "cells";
  }

  function toggleCellSel(row, key) {
    const k = cellSelKey(row.id, key);
    if (selectedCells[k]) delete selectedCells[k];
    else selectedCells[k] = true;
    rebuildRowsFromCells();
    selected = { rowId: row.id, key: key };
    selectMode = "cells";
  }

  function fillRowCells(row, on) {
    (sheet.columns || []).forEach(function (col) {
      markCell(row.id, col.key, on);
    });
  }

  function rowFullySelected(row) {
    return (sheet.columns || []).every(function (col) {
      return !!selectedCells[cellSelKey(row.id, col.key)];
    });
  }

  function selectWholeColumn(col) {
    if (!sheet || !col) return;
    const vis = visibleRows();
    clearSelection();
    vis.forEach(function (row) {
      markCell(row.id, col.key, true);
      selectedRows[row.id] = true;
    });
    const first = vis[0] || sheet.rows[0];
    selected = { rowId: first ? first.id : 0, key: col.key };
    anchor = { rowId: selected.rowId, key: col.key };
    anchorRowId = selected.rowId;
    selectMode = "cells";
  }

  function selectWholeRow(row) {
    clearSelection();
    fillRowCells(row, true);
    selectedRows[row.id] = true;
    selected = { rowId: row.id, key: sheet.columns[0] ? sheet.columns[0].key : "" };
    anchor = { rowId: row.id, key: selected.key };
    anchorRowId = row.id;
    selectMode = "row";
  }

  function selectRowRange(toRow) {
    const vis = visibleRows();
    const ids = vis.map(function (r) {
      return r.id;
    });
    const fromId = anchorRowId || (anchor && anchor.rowId) || toRow.id;
    const a = ids.indexOf(fromId);
    const b = ids.indexOf(toRow.id);
    if (a < 0 || b < 0) {
      selectWholeRow(toRow);
      return;
    }
    const start = Math.min(a, b);
    const end = Math.max(a, b);
    selectedCells = {};
    selectedRows = {};
    for (let i = start; i <= end; i++) {
      fillRowCells(vis[i], true);
      selectedRows[vis[i].id] = true;
    }
    selected = { rowId: toRow.id, key: sheet.columns[0] ? sheet.columns[0].key : "" };
    selectMode = "row";
  }

  function toggleWholeRow(row) {
    if (selectedRows[row.id] && rowFullySelected(row)) {
      fillRowCells(row, false);
    } else {
      fillRowCells(row, true);
    }
    rebuildRowsFromCells();
    selected = { rowId: row.id, key: sheet.columns[0] ? sheet.columns[0].key : "" };
    selectMode = "row";
  }

  function rangeCellItems(from, toRow, toKey) {
    const items = [];
    if (!sheet) return items;
    const vis = visibleRows();
    const keys = sheet.columns.map(function (c) {
      return c.key;
    });
    const r0 = vis.findIndex(function (r) {
      return r.id === from.rowId;
    });
    const r1 = vis.findIndex(function (r) {
      return r.id === toRow.id;
    });
    const c0 = keys.indexOf(from.key);
    const c1 = keys.indexOf(toKey);
    if (r0 < 0 || r1 < 0 || c0 < 0 || c1 < 0) {
      return [{ row: toRow, key: toKey }];
    }
    const rs = Math.min(r0, r1);
    const re = Math.max(r0, r1);
    const cs = Math.min(c0, c1);
    const ce = Math.max(c0, c1);
    for (let r = rs; r <= re; r++) {
      for (let c = cs; c <= ce; c++) {
        items.push({ row: vis[r], key: keys[c] });
      }
    }
    return items;
  }

  function visibleRows() {
    if (!sheet) return [];
    return sheet.rows.filter(rowMatches);
  }

  function rowMatches(row) {
    const op = filter.op;
    const needle = (filter.value || "").toLowerCase();
    const keys = filter.key
      ? [filter.key]
      : (sheet.columns || []).map(function (c) {
          return c.key;
        });
    if (op === "empty" || op === "not_empty") {
      const anyEmpty = keys.some(function (key) {
        return cellOf(row, key).v.trim() === "";
      });
      const allEmpty = keys.every(function (key) {
        return cellOf(row, key).v.trim() === "";
      });
      if (filter.key) return op === "empty" ? anyEmpty : !anyEmpty;
      return op === "empty" ? allEmpty : !allEmpty;
    }
    if (needle === "" && (op === "contains" || op === "equals")) return true;
    if (op === "not_equals") {
      return keys.every(function (key) {
        return cellOf(row, key).v.toLowerCase() !== needle;
      });
    }
    return keys.some(function (key) {
      const val = cellOf(row, key).v.toLowerCase();
      if (op === "contains") return val.indexOf(needle) !== -1;
      if (op === "equals") return val === needle;
      return true;
    });
  }

  function uniqueKey(title) {
    let base = String(title || "col")
      .toLowerCase()
      .replace(/[^a-z0-9_\-]/g, "");
    if (!base) base = "col";
    let key = base;
    let n = 2;
    const used = {};
    (sheet.columns || []).forEach(function (c) {
      used[c.key] = true;
    });
    while (used[key]) {
      key = base + "_" + n;
      n++;
    }
    return key;
  }

  function inCopyField(node) {
    if (!node) return true;
    if (cellEdit && cellEdit.input && node === cellEdit.input) return true;
    if (node.classList && node.classList.contains("emg-cell") && node.classList.contains("is-edit")) return true;
    if (node.closest && node.closest("#emg-sheet")) {
      return !!(cellEdit && cellEdit.input === node);
    }
    return true;
  }

  function hasOsTextSelection() {
    const sel = window.getSelection();
    if (!sel || sel.isCollapsed) return false;
    return String(sel).replace(/\s+/g, "").length > 0;
  }

  function clearGridSelection() {
    endCellEdit(true);
    clearSelection();
    selected = { rowId: 0, key: "" };
    anchor = { rowId: 0, key: "" };
    anchorRowId = 0;
    selectMode = "cell";
    enableStyle(false);
    paintSelection();
  }

  function clampSheetZoom(n) {
    let z = Math.round(Number(n) * 10) / 10;
    if (z < ZOOM_MIN) z = ZOOM_MIN;
    if (z > ZOOM_MAX) z = ZOOM_MAX;
    return z;
  }

  function applySheetZoom() {
    const table = $("emg-sheet");
    const label = $("emg-zoom-label");
    if (table) table.style.zoom = String(sheetZoom);
    if (label) label.textContent = Math.round(sheetZoom * 100) + "%";
    try {
      window.localStorage.setItem(ZOOM_KEY, String(sheetZoom));
    } catch (e) {}
  }

  function setSheetZoom(n) {
    sheetZoom = clampSheetZoom(n);
    applySheetZoom();
  }

  function selectionMatrix() {
    if (!sheet) return null;
    const keys = sheet.columns.map(function (c) {
      return c.key;
    });
    const rowAt = {};
    sheet.rows.forEach(function (r, i) {
      rowAt[r.id] = i;
    });
    let minR = Infinity;
    let maxR = -1;
    let minC = Infinity;
    let maxC = -1;
    const picked = [];
    Object.keys(selectedCells).forEach(function (raw) {
      const parsed = parseSelKey(raw);
      if (!parsed) return;
      const ri = rowAt[parsed.rowId];
      const ci = keys.indexOf(parsed.key);
      if (ri == null || ri < 0 || ci < 0) return;
      if (ri < minR) minR = ri;
      if (ri > maxR) maxR = ri;
      if (ci < minC) minC = ci;
      if (ci > maxC) maxC = ci;
      picked.push({ ri: ri, ci: ci });
    });
    if (!picked.length || minR === Infinity) return null;
    const h = maxR - minR + 1;
    const w = maxC - minC + 1;
    const mark = {};
    picked.forEach(function (p) {
      mark[p.ri + ":" + p.ci] = true;
    });
    const grid = [];
    for (let r = 0; r < h; r++) {
      const line = [];
      for (let c = 0; c < w; c++) {
        if (mark[minR + r + ":" + (minC + c)]) {
          line.push(cellOf(sheet.rows[minR + r], keys[minC + c]));
        } else {
          line.push(null);
        }
      }
      grid.push(line);
    }
    return { grid: grid, h: h, w: w };
  }

  let fillDrag = null;

  function selectionRect() {
    if (!sheet) return null;
    const vis = visibleRows();
    const keys = sheet.columns.map(function (c) {
      return c.key;
    });
    const rowAt = {};
    vis.forEach(function (r, i) {
      rowAt[r.id] = i;
    });
    let minR = Infinity;
    let maxR = -1;
    let minC = Infinity;
    let maxC = -1;
    let n = 0;
    Object.keys(selectedCells).forEach(function (raw) {
      const parsed = parseSelKey(raw);
      if (!parsed) return;
      const ri = rowAt[parsed.rowId];
      const ci = keys.indexOf(parsed.key);
      if (ri == null || ri < 0 || ci < 0) return;
      if (ri < minR) minR = ri;
      if (ri > maxR) maxR = ri;
      if (ci < minC) minC = ci;
      if (ci > maxC) maxC = ci;
      n++;
    });
    if (!n || minR === Infinity) return null;
    const h = maxR - minR + 1;
    const w = maxC - minC + 1;
    if (n !== h * w) return null;
    return { minR: minR, maxR: maxR, minC: minC, maxC: maxC, h: h, w: w };
  }

  function snapshotRect(rect) {
    const vis = visibleRows();
    const keys = sheet.columns.map(function (c) {
      return c.key;
    });
    const grid = [];
    for (let r = rect.minR; r <= rect.maxR; r++) {
      const line = [];
      for (let c = rect.minC; c <= rect.maxC; c++) {
        line.push(cellOf(vis[r], keys[c]).v);
      }
      grid.push(line);
    }
    return grid;
  }

  function cellFromPoint(x, y) {
    const node = document.elementFromPoint(x, y);
    if (!node || !node.closest) return null;
    const td = node.closest("#emg-sheet tbody td");
    if (!td) return null;
    const input = td.querySelector(".emg-cell");
    if (!input) return null;
    const tr = td.closest("tr");
    if (!tr || !sheet) return null;
    const vis = visibleRows();
    const ri = vis.findIndex(function (r) {
      return String(r.id) === String(tr.dataset.rowId);
    });
    const ci = sheet.columns.findIndex(function (c) {
      return c.key === input.getAttribute("data-key");
    });
    if (ri < 0 || ci < 0) return null;
    return { ri: ri, ci: ci };
  }

  function expandFillRect(src, hover) {
    let minR = src.minR;
    let maxR = src.maxR;
    let minC = src.minC;
    let maxC = src.maxC;
    const dR = hover.ri < src.minR ? hover.ri - src.minR : hover.ri > src.maxR ? hover.ri - src.maxR : 0;
    const dC = hover.ci < src.minC ? hover.ci - src.minC : hover.ci > src.maxC ? hover.ci - src.maxC : 0;
    if (Math.abs(dR) >= Math.abs(dC)) {
      if (dR > 0) maxR = hover.ri;
      else if (dR < 0) minR = hover.ri;
    } else {
      if (dC > 0) maxC = hover.ci;
      else if (dC < 0) minC = hover.ci;
    }
    return { minR: minR, maxR: maxR, minC: minC, maxC: maxC };
  }

  function clearFillPreview() {
    document.querySelectorAll("#emg-sheet .emg-cell.is-fill").forEach(function (el) {
      el.classList.remove("is-fill");
    });
  }

  function paintFillPreview(range) {
    clearFillPreview();
    if (!range || !sheet) return;
    const vis = visibleRows();
    const keys = sheet.columns.map(function (c) {
      return c.key;
    });
    for (let r = range.minR; r <= range.maxR; r++) {
      const tr = document.querySelector('#emg-sheet tbody tr[data-row-id="' + vis[r].id + '"]');
      if (!tr) continue;
      for (let c = range.minC; c <= range.maxC; c++) {
        const input = tr.querySelector('.emg-cell[data-key="' + keys[c] + '"]');
        if (input) input.classList.add("is-fill");
      }
    }
  }

  function placeFillHandle() {
    const old = $("emg-fill-handle");
    if (fillDrag) return;
    if (!sheet || cellEdit || paintOn) {
      if (old) old.remove();
      return;
    }
    const rect = selectionRect();
    if (!rect) {
      if (old) old.remove();
      return;
    }
    const vis = visibleRows();
    const keys = sheet.columns.map(function (c) {
      return c.key;
    });
    const tr = document.querySelector('#emg-sheet tbody tr[data-row-id="' + vis[rect.maxR].id + '"]');
    const td = tr ? tr.querySelector('td[data-col-key="' + keys[rect.maxC] + '"]') : null;
    if (!td) {
      if (old) old.remove();
      return;
    }
    let handle = old;
    if (!handle) {
      handle = document.createElement("span");
      handle.id = "emg-fill-handle";
      handle.className = "emg-fill-handle";
      handle.title = "Drag to fill";
      handle.addEventListener("mousedown", onFillHandleDown);
    }
    td.appendChild(handle);
  }

  function onFillHandleDown(ev) {
    ev.preventDefault();
    ev.stopPropagation();
    if (!sheet || paintOn) return;
    const rect = selectionRect();
    if (!rect) return;
    endCellEdit(true);
    fillDrag = { src: rect, vals: snapshotRect(rect) };
    document.body.classList.add("emg-is-fill");
    document.addEventListener("mousemove", onFillMove);
    document.addEventListener("mouseup", onFillUp);
  }

  function onFillMove(ev) {
    if (!fillDrag) return;
    const hover = cellFromPoint(ev.clientX, ev.clientY);
    if (!hover) return;
    fillDrag.preview = expandFillRect(fillDrag.src, hover);
    paintFillPreview(fillDrag.preview);
  }

  function onFillUp() {
    document.removeEventListener("mousemove", onFillMove);
    document.removeEventListener("mouseup", onFillUp);
    document.body.classList.remove("emg-is-fill");
    const drag = fillDrag;
    fillDrag = null;
    clearFillPreview();
    if (!drag || !drag.preview || !sheet) {
      placeFillHandle();
      return;
    }
    const src = drag.src;
    const range = drag.preview;
    const same = range.minR === src.minR && range.maxR === src.maxR && range.minC === src.minC && range.maxC === src.maxC;
    if (same) {
      placeFillHandle();
      return;
    }
    const vis = visibleRows();
    const keys = sheet.columns.map(function (c) {
      return c.key;
    });
    commit(function () {
      for (let r = range.minR; r <= range.maxR; r++) {
        for (let c = range.minC; c <= range.maxC; c++) {
          const sr = ((r - src.minR) % src.h + src.h) % src.h;
          const sc = ((c - src.minC) % src.w + src.w) % src.w;
          setCell(vis[r], keys[c], { v: drag.vals[sr][sc] });
        }
      }
    });
    selectedCells = {};
    selectedRows = {};
    for (let r = range.minR; r <= range.maxR; r++) {
      selectedRows[vis[r].id] = true;
      for (let c = range.minC; c <= range.maxC; c++) {
        markCell(vis[r].id, keys[c], true);
      }
    }
    selected = { rowId: vis[range.maxR].id, key: keys[range.maxC] };
    selectMode = "cells";
    renderSheet();
    status("Filled " + (range.maxR - range.minR + 1) + "×" + (range.maxC - range.minC + 1) + ".", "ok");
  }

  function tsvEscape(v) {
    const s = String(v == null ? "" : v);
    if (/[\t\n\r"]/.test(s)) return '"' + s.replace(/"/g, '""') + '"';
    return s;
  }

  function matrixToTsv(matrix) {
    return matrix.grid
      .map(function (line) {
        return line
          .map(function (cell) {
            return cell ? tsvEscape(cell.v) : "";
          })
          .join("\t");
      })
      .join("\n");
  }

  function parseTsv(text) {
    text = String(text || "").replace(/\r\n/g, "\n").replace(/\r/g, "\n");
    if (text.slice(-1) === "\n") text = text.slice(0, -1);
    if (text === "") return [];
    const rows = [];
    let row = [];
    let cell = "";
    let q = false;
    for (let i = 0; i < text.length; i++) {
      const ch = text[i];
      if (q) {
        if (ch === '"' && text[i + 1] === '"') {
          cell += '"';
          i += 1;
        } else if (ch === '"') {
          q = false;
        } else {
          cell += ch;
        }
      } else if (ch === '"') {
        q = true;
      } else if (ch === "\t") {
        row.push(cell);
        cell = "";
      } else if (ch === "\n") {
        row.push(cell);
        rows.push(row);
        row = [];
        cell = "";
      } else {
        cell += ch;
      }
    }
    row.push(cell);
    rows.push(row);
    return rows;
  }

  function tsvToMatrix(rows) {
    if (!rows.length) return null;
    const w = rows.reduce(function (m, line) {
      return Math.max(m, line.length);
    }, 0);
    const grid = rows.map(function (line) {
      const out = [];
      for (let c = 0; c < w; c++) {
        out.push({ v: line[c] != null ? String(line[c]) : "", bg: "", color: "", bold: false });
      }
      return out;
    });
    return { grid: grid, h: grid.length, w: w };
  }

  function ensureGridSize(r0, c0, h, w) {
    while (sheet.columns.length < c0 + w) {
      sheet.columns.push({
        id: nextTempId--,
        grid_id: sheet.grid.id,
        key: uniqueKey("column"),
        title: "Column",
        type: "text",
        width: 140,
        sort_order: sheet.columns.length,
      });
    }
    while (sheet.rows.length < r0 + h) {
      sheet.rows.push({ id: nextTempId--, sort_order: 0, cells: {} });
    }
  }

  function pasteMatrix(matrix, originRowId, originKey) {
    if (!sheet || !matrix || !matrix.h) return;
    const r0 = sheet.rows.findIndex(function (r) {
      return r.id === originRowId;
    });
    const c0 = sheet.columns.findIndex(function (c) {
      return c.key === originKey;
    });
    if (r0 < 0 || c0 < 0) {
      status("Click a cell to paste into.", "err");
      return;
    }
    commit(function () {
      ensureGridSize(r0, c0, matrix.h, matrix.w);
      const keys = sheet.columns.map(function (c) {
        return c.key;
      });
      for (let r = 0; r < matrix.h; r++) {
        for (let c = 0; c < matrix.w; c++) {
          const cell = matrix.grid[r][c];
          if (!cell) continue;
          setCell(sheet.rows[r0 + r], keys[c0 + c], {
            v: cell.v,
            bg: cell.bg || "",
            color: cell.color || "",
            bold: !!cell.bold,
          });
        }
      }
    });
    selectedCells = {};
    selectedRows = {};
    for (let r = 0; r < matrix.h; r++) {
      const row = sheet.rows[r0 + r];
      if (!row) continue;
      selectedRows[row.id] = true;
      for (let c = 0; c < matrix.w; c++) {
        if (!matrix.grid[r][c]) continue;
        const col = sheet.columns[c0 + c];
        if (col) markCell(row.id, col.key, true);
      }
    }
    selected = { rowId: originRowId, key: originKey };
    anchor = { rowId: originRowId, key: originKey };
    renderSheet();
    status("Pasted " + matrix.h + "×" + matrix.w + ".", "ok");
  }

  function renderList() {
    const list = $("emg-list");
    if (!list) return;
    list.innerHTML = "";
    grids.forEach(function (g) {
      const li = document.createElement("li");
      const btn = document.createElement("button");
      btn.type = "button";
      btn.textContent = g.id === activeId && sheet ? sheet.grid.name : g.name;
      if (g.id === activeId) btn.className = "is-on";
      btn.addEventListener("click", function () {
        if (g.id === activeId) return;
        confirmLeave().then(function (ok) {
          if (ok) openGrid(g.id);
        });
      });
      li.appendChild(btn);
      list.appendChild(li);
    });
  }

  function enableSheet(on) {
    [
      "emg-rename",
      "emg-add-col",
      "emg-add-row",
      "emg-del-grid",
      "emg-export-fmt",
      "emg-export",
      "emg-filter-col",
      "emg-filter-op",
      "emg-filter-val",
      "emg-filter-clear",
      "emg-paint",
      "emg-esc",
      "emg-zoom-in",
      "emg-zoom-out",
    ].forEach(function (id) {
      const node = $(id);
      if (node) node.disabled = !on;
    });
    syncRowButtons();
    syncHistoryUi();
  }

  function enableStyle(on) {
    ["emg-bg-btn", "emg-fg-btn", "emg-bold", "emg-clear-style"].forEach(function (id) {
      const node = $(id);
      if (node) node.disabled = !on;
    });
  }

  function syncRowButtons() {
    const has = !!sheet && selectedIdList().length > 0;
    ["emg-row-before", "emg-row-after", "emg-del-rows"].forEach(function (id) {
      const node = $(id);
      if (node) node.disabled = !has;
    });
  }

  function fillFilterCols() {
    const sel = $("emg-filter-col");
    if (!sel) return;
    const current = filter.key;
    sel.innerHTML = "";
    const all = document.createElement("option");
    all.value = "";
    all.textContent = "All columns";
    sel.appendChild(all);
    if (!sheet) return;
    sheet.columns.forEach(function (col) {
      const opt = document.createElement("option");
      opt.value = col.key;
      opt.textContent = col.title;
      sel.appendChild(opt);
    });
    sel.value = current;
  }

  function renderSheet() {
    endCellEdit(true);
    const table = $("emg-sheet");
    const empty = $("emg-empty");
    if (!table) return;
    const thead = table.querySelector("thead");
    const tbody = table.querySelector("tbody");
    closeColPop();
    thead.innerHTML = "";
    tbody.innerHTML = "";
    if (!sheet) {
      table.classList.add("is-hidden");
      if (empty) empty.classList.remove("is-hidden");
      enableSheet(false);
      enableStyle(false);
      return;
    }
    if (empty) empty.classList.add("is-hidden");
    table.classList.remove("is-hidden");
    enableSheet(true);
    $("emg-rename").value = sheet.grid.name;
    fillFilterCols();
    const hr = document.createElement("tr");
    const corner = document.createElement("th");
    corner.className = "emg-row-num";
    hr.appendChild(corner);
    sheet.columns.forEach(function (col, idx) {
      hr.appendChild(headerCell(col, idx));
    });
    thead.appendChild(hr);
    sheet.rows.forEach(function (row, ridx) {
      tbody.appendChild(bodyRow(row, ridx));
    });
    applyFilterView();
    paintSelection();
    applySheetZoom();
  }

  function colWidth(col) {
    let w = col && col.width ? Number(col.width) : 140;
    if (w < 60) w = 60;
    if (w > 640) w = 640;
    return w;
  }

  function applyColWidth(col) {
    const w = colWidth(col) + "px";
    document.querySelectorAll("#emg-sheet [data-col-key=\"" + col.key + "\"]").forEach(function (el) {
      el.style.width = w;
      el.style.minWidth = w;
      el.style.maxWidth = w;
    });
  }

  function headerCell(col, idx) {
    const th = document.createElement("th");
    th.dataset.colKey = col.key;
    const w = colWidth(col) + "px";
    th.style.width = w;
    th.style.minWidth = w;
    th.style.maxWidth = w;
    const wrap = document.createElement("div");
    wrap.className = "emg-colhead";
    const tools = document.createElement("div");
    tools.className = "emg-colhead-tools";
    const pick = document.createElement("button");
    pick.type = "button";
    pick.className = "emg-col-pick dashicons dashicons-arrow-down-alt2";
    pick.title = "Select column — Ctrl/⌘+C to copy, Ctrl/⌘+V to paste";
    pick.addEventListener("click", function (ev) {
      ev.preventDefault();
      ev.stopPropagation();
      endCellEdit(true);
      selectWholeColumn(col);
      enableStyle(Object.keys(selectedCells).length > 0);
      syncStyleFromSelection();
      paintSelection();
      const first = visibleRows()[0];
      if (first) {
        const tr = document.querySelector('#emg-sheet tbody tr[data-row-id="' + first.id + '"]');
        const inp = tr ? tr.querySelector('.emg-cell[data-key="' + col.key + '"]') : null;
        if (inp) {
          pointerSelecting = true;
          inp.focus();
          window.setTimeout(function () {
            pointerSelecting = false;
          }, 0);
        }
      }
    });
    const gear = document.createElement("button");
    gear.type = "button";
    gear.className = "emg-col-gear dashicons dashicons-admin-generic";
    gear.title = "Column settings";
    gear.addEventListener("click", function (ev) {
      ev.preventDefault();
      ev.stopPropagation();
      if (colPopIdx === idx && !$("emg-col-pop").classList.contains("is-hidden")) {
        closeColPop();
        return;
      }
      openColPop(gear, col, idx);
    });
    tools.appendChild(pick);
    tools.appendChild(gear);
    const title = document.createElement("input");
    title.type = "text";
    title.value = col.title;
    title.addEventListener("change", function () {
      commit(function () {
        col.title = title.value || "Column";
      });
      fillFilterCols();
      const name = $("emg-col-pop-name");
      if (name && colPopIdx === idx) name.textContent = col.title;
    });
    wrap.appendChild(tools);
    wrap.appendChild(title);
    th.appendChild(wrap);
    const grip = document.createElement("span");
    grip.className = "emg-col-resizer";
    grip.title = "Drag to resize column";
    grip.addEventListener("mousedown", function (ev) {
      ev.preventDefault();
      ev.stopPropagation();
      startResize(col, ev.clientX, grip);
    });
    th.appendChild(grip);
    return th;
  }

  function closeColPop() {
    colPopIdx = -1;
    const pop = $("emg-col-pop");
    if (pop) pop.classList.add("is-hidden");
    document.querySelectorAll(".emg-col-gear.is-on").forEach(function (el) {
      el.classList.remove("is-on");
    });
  }

  function placeColPop(gear) {
    const pop = $("emg-col-pop");
    if (!pop || !gear) return;
    pop.classList.remove("is-hidden");
    const r = gear.getBoundingClientRect();
    const w = pop.offsetWidth || 188;
    let left = r.left;
    if (left + w > window.innerWidth - 8) left = Math.max(8, window.innerWidth - w - 8);
    pop.style.left = left + "px";
    pop.style.top = r.bottom + 8 + "px";
    pop.style.setProperty("--emg-arrow", Math.max(10, Math.min(w - 16, r.left - left + r.width / 2 - 4)) + "px");
  }

  function openColPop(gear, col, idx) {
    closeColPop();
    colPopIdx = idx;
    gear.classList.add("is-on");
    const name = $("emg-col-pop-name");
    const type = $("emg-col-pop-type");
    if (name) name.textContent = col.title || "Column";
    if (type) type.value = col.type || "text";
    placeColPop(gear);
  }

  function startResize(col, startX, grip) {
    resizing = { col: col, startX: startX, startW: colWidth(col) };
    grip.classList.add("is-on");
    function move(ev) {
      if (!resizing) return;
      let w = resizing.startW + (ev.clientX - resizing.startX);
      if (w < 60) w = 60;
      if (w > 640) w = 640;
      col.width = w;
      applyColWidth(col);
    }
    function up() {
      document.removeEventListener("mousemove", move);
      document.removeEventListener("mouseup", up);
      grip.classList.remove("is-on");
      if (!resizing) return;
      const nextW = colWidth(col);
      const prevW = resizing.startW;
      resizing = null;
      if (nextW === prevW) return;
      col.width = prevW;
      commit(function () {
        col.width = nextW;
      });
      applyColWidth(col);
    }
    document.addEventListener("mousemove", move);
    document.addEventListener("mouseup", up);
  }

  function bodyRow(row, ridx) {
    const tr = document.createElement("tr");
    tr.dataset.rowId = String(row.id);
    const num = document.createElement("th");
    num.className = "emg-row-num";
    const nbtn = document.createElement("button");
    nbtn.type = "button";
    nbtn.textContent = String(ridx + 1);
    nbtn.title = "Select row (Shift: range, Ctrl/⌘: add or remove)";
    nbtn.addEventListener("click", function (ev) {
      ev.preventDefault();
      if (paintOn) {
        applyPaintRows(ev.shiftKey ? rangeFromClick(row) : [row]);
        return;
      }
      onRowIndexClick(row, ev);
    });
    num.appendChild(nbtn);
    tr.appendChild(num);
    sheet.columns.forEach(function (col) {
      const td = document.createElement("td");
      td.dataset.colKey = col.key;
      const cw = colWidth(col) + "px";
      td.style.width = cw;
      td.style.minWidth = cw;
      td.style.maxWidth = cw;
      if (col.type === "bool") td.className = "emg-bool";
      const input = document.createElement("input");
      const cell = cellOf(row, col.key);
      input.className = "emg-cell";
      input.dataset.key = col.key;
      input.type = col.type === "number" ? "number" : col.type === "date" ? "date" : "text";
      if (col.type === "bool") {
        input.type = "checkbox";
        input.checked = cell.v === "1" || cell.v === "true";
      } else {
        input.value = cell.v;
      }
      applyLook(input, cell);
      if (col.type !== "bool") input.readOnly = true;
      input.addEventListener("mousedown", function (ev) {
        pointerSelecting = true;
        if (paintOn) {
          ev.preventDefault();
          const items = ev.shiftKey
            ? rangeCellItems(anchor.rowId ? anchor : { rowId: row.id, key: col.key }, row, col.key)
            : [{ row: row, key: col.key }];
          applyPaintCells(items);
          return;
        }
        const editingThis = cellEdit && cellEdit.input === input;
        if (col.type !== "bool" && !editingThis) {
          ev.preventDefault();
          if (cellEdit) endCellEdit(true);
          onCellPointer(row, col.key, ev);
          input.focus();
          return;
        }
        onCellPointer(row, col.key, ev);
      });
      input.addEventListener("dblclick", function (ev) {
        if (paintOn || col.type === "bool") return;
        ev.preventDefault();
        startCellEdit(row, col, input);
      });
      input.addEventListener("focus", function () {
        if (paintOn || pointerSelecting) return;
        if (cellEdit && cellEdit.input === input) return;
        if (selectedCells[cellSelKey(row.id, col.key)] && Object.keys(selectedCells).length > 1) return;
        selectSingleCell(row, col.key);
        syncStyleBar(cellOf(row, col.key));
        enableStyle(true);
        paintSelection();
      });
      input.addEventListener("blur", function () {
        if (cellEdit && cellEdit.input === input) endCellEdit(true);
      });
      input.addEventListener("change", function () {
        if (cellEdit && cellEdit.input === input) return;
        const val = col.type === "bool" ? (input.checked ? "1" : "0") : input.value;
        commit(function () {
          setCell(row, col.key, { v: val });
        });
        applyFilterView();
      });
      input.addEventListener("keydown", function (ev) {
        if (ev.key === "F2" && col.type !== "bool" && !(cellEdit && cellEdit.input === input)) {
          ev.preventDefault();
          startCellEdit(row, col, input);
          return;
        }
        if (ev.key === "Enter") {
          ev.preventDefault();
          if (cellEdit && cellEdit.input === input) endCellEdit(true);
          focusOffset(input, 1, 0);
        }
        if (ev.key === "Tab") {
          ev.preventDefault();
          if (cellEdit && cellEdit.input === input) endCellEdit(true);
          focusOffset(input, 0, ev.shiftKey ? -1 : 1);
        }
      });
      td.appendChild(input);
      tr.appendChild(td);
    });
    return tr;
  }

  function rangeFromClick(row) {
    const vis = visibleRows();
    const ids = vis.map(function (r) {
      return r.id;
    });
    const idx = ids.indexOf(row.id);
    if (anchorRowId && ids.indexOf(anchorRowId) !== -1) {
      const from = ids.indexOf(anchorRowId);
      const start = Math.min(from, idx);
      const end = Math.max(from, idx);
      return vis.slice(start, end + 1);
    }
    return [row];
  }

  function endCellEdit(save) {
    if (!cellEdit) return;
    const ed = cellEdit;
    cellEdit = null;
    ed.input.readOnly = true;
    ed.input.classList.remove("is-edit");
    if (save === false) {
      ed.input.value = ed.orig;
      return;
    }
    if (ed.input.value !== ed.orig) {
      commit(function () {
        setCell(ed.row, ed.key, { v: ed.input.value });
      });
      applyFilterView();
    }
    placeFillHandle();
  }

  function startCellEdit(row, col, input) {
    if (!input || (col && col.type === "bool") || input.type === "checkbox") return;
    if (cellEdit && cellEdit.input === input) return;
    endCellEdit(true);
    cellEdit = { input: input, row: row, key: col.key, orig: input.value };
    input.readOnly = false;
    input.classList.add("is-edit");
    input.focus();
    input.select();
    placeFillHandle();
  }

  function onCellPointer(row, key, ev) {
    const cmd = ev.metaKey || ev.ctrlKey;
    if (ev.shiftKey) {
      selectCellRange(row, key);
    } else if (cmd) {
      ev.preventDefault();
      toggleCellSel(row, key);
    } else {
      selectSingleCell(row, key);
    }
    syncStyleFromSelection();
    enableStyle(Object.keys(selectedCells).length > 0);
    paintSelection();
  }

  function onRowIndexClick(row, ev) {
    const cmd = ev.metaKey || ev.ctrlKey;
    if (ev.shiftKey) {
      selectRowRange(row);
    } else if (cmd) {
      toggleWholeRow(row);
    } else {
      selectWholeRow(row);
    }
    enableStyle(Object.keys(selectedCells).length > 0);
    syncStyleFromSelection();
    paintSelection();
  }

  function applyLook(input, cell) {
    if (input.type === "checkbox") {
      input.style.background = "";
      input.style.backgroundColor = "";
      input.style.color = "";
      input.style.fontWeight = "";
      const td = input.parentNode;
      if (td && td.style) td.style.background = cell.bg || "";
      return;
    }
    input.style.background = cell.bg || "";
    input.style.color = cell.color || "";
    input.style.fontWeight = cell.bold ? "700" : "";
  }

  function setColorField(which, hex) {
    const val = hex || (which === "fg" ? "#1d2327" : "#ffffff");
    const inp = $(which === "fg" ? "emg-fg" : "emg-bg");
    const btn = $(which === "fg" ? "emg-fg-btn" : "emg-bg-btn");
    if (inp) inp.value = val;
    if (btn) {
      btn.style.background = val;
      btn.title = val;
    }
  }

  function syncStyleBar(cell) {
    setColorField("bg", cell.bg || "#ffffff");
    setColorField("fg", cell.color || "#1d2327");
    $("emg-bold").checked = !!cell.bold;
  }

  function closeColorPop() {
    colorPopField = "";
    colorDrag = "";
    const pop = $("emg-color-pop");
    if (pop) pop.classList.add("is-hidden");
  }

  function hexToRgb(hex) {
    const m = /^#?([0-9a-fA-F]{6})$/.exec(String(hex || ""));
    if (!m) return { r: 255, g: 255, b: 255 };
    const n = parseInt(m[1], 16);
    return { r: (n >> 16) & 255, g: (n >> 8) & 255, b: n & 255 };
  }

  function rgbToHex(r, g, b) {
    function pad(n) {
      return ("0" + Math.round(Math.max(0, Math.min(255, n))).toString(16)).slice(-2);
    }
    return "#" + pad(r) + pad(g) + pad(b);
  }

  function rgbToHsv(r, g, b) {
    r /= 255;
    g /= 255;
    b /= 255;
    const max = Math.max(r, g, b);
    const min = Math.min(r, g, b);
    const d = max - min;
    let h = 0;
    const s = max === 0 ? 0 : d / max;
    const v = max;
    if (d) {
      if (max === r) h = ((g - b) / d) % 6;
      else if (max === g) h = (b - r) / d + 2;
      else h = (r - g) / d + 4;
      h *= 60;
      if (h < 0) h += 360;
    }
    return { h: h, s: s, v: v };
  }

  function hsvToRgb(h, s, v) {
    const c = v * s;
    const x = c * (1 - Math.abs(((h / 60) % 2) - 1));
    const m = v - c;
    let r = 0;
    let g = 0;
    let b = 0;
    if (h < 60) {
      r = c;
      g = x;
    } else if (h < 120) {
      r = x;
      g = c;
    } else if (h < 180) {
      g = c;
      b = x;
    } else if (h < 240) {
      g = x;
      b = c;
    } else if (h < 300) {
      r = x;
      b = c;
    } else {
      r = c;
      b = x;
    }
    return { r: (r + m) * 255, g: (g + m) * 255, b: (b + m) * 255 };
  }

  function hsvToHex(hsv) {
    const rgb = hsvToRgb(hsv.h, hsv.s, hsv.v);
    return rgbToHex(rgb.r, rgb.g, rgb.b);
  }

  function hueHex(h) {
    const rgb = hsvToRgb(h, 1, 1);
    return rgbToHex(rgb.r, rgb.g, rgb.b);
  }

  function currentPopHex() {
    return hsvToHex(colorPopHsv);
  }

  function syncColorPopUi(writeHex) {
    const sv = $("emg-color-sv");
    const svCur = $("emg-color-sv-cur");
    const hueBar = $("emg-color-hue");
    const hueCur = $("emg-color-hue-cur");
    const preview = $("emg-color-preview");
    const hexInp = $("emg-color-pop-hex");
    const hex = currentPopHex();
    if (sv) sv.style.setProperty("--emg-hue", hueHex(colorPopHsv.h));
    if (sv && svCur) {
      svCur.style.left = colorPopHsv.s * sv.clientWidth + "px";
      svCur.style.top = (1 - colorPopHsv.v) * sv.clientHeight + "px";
    }
    if (hueBar && hueCur) {
      hueCur.style.left = (colorPopHsv.h / 360) * hueBar.clientWidth + "px";
    }
    if (preview) preview.style.background = hex;
    if (writeHex !== false && hexInp && document.activeElement !== hexInp) {
      hexInp.value = hex;
    }
  }

  function colorFromPoint(kind, clientX, clientY) {
    const el = kind === "hue" ? $("emg-color-hue") : $("emg-color-sv");
    if (!el) return;
    const r = el.getBoundingClientRect();
    const x = Math.max(0, Math.min(1, (clientX - r.left) / r.width));
    const y = Math.max(0, Math.min(1, (clientY - r.top) / r.height));
    if (kind === "hue") colorPopHsv.h = x * 360;
    else {
      colorPopHsv.s = x;
      colorPopHsv.v = 1 - y;
    }
    syncColorPopUi(true);
  }

  function openColorPop(which, anchor) {
    const pop = $("emg-color-pop");
    if (!pop || !anchor) return;
    colorPopField = which;
    const cur = $(which === "fg" ? "emg-fg" : "emg-bg");
    const hex = cur && cur.value ? cur.value : which === "fg" ? "#1d2327" : "#ffffff";
    const rgb = hexToRgb(hex);
    colorPopHsv = rgbToHsv(rgb.r, rgb.g, rgb.b);
    const title = $("emg-color-pop-title");
    if (title) title.textContent = which === "fg" ? "Text" : "Fill";
    renderPalette();
    pop.classList.remove("is-hidden");
    const r = anchor.getBoundingClientRect();
    const w = pop.offsetWidth || 220;
    let left = r.left;
    if (left + w > window.innerWidth - 8) left = Math.max(8, window.innerWidth - w - 8);
    pop.style.left = left + "px";
    pop.style.top = r.bottom + 8 + "px";
    syncColorPopUi(true);
  }

  function pickColorPop(hex, addToHistory) {
    if (!colorPopField) return;
    let value = hex != null ? String(hex) : "";
    if (!/^#[0-9a-fA-F]{6}$/.test(value)) {
      value = $("emg-color-pop-hex") ? $("emg-color-pop-hex").value : "";
    }
    if (!/^#[0-9a-fA-F]{6}$/.test(value)) value = currentPopHex();
    value = value.toLowerCase();
    setColorField(colorPopField, value);
    if (colorPopField === "fg") styleChange({ color: value });
    else styleChange({ bg: value });
    if (addToHistory !== false) rememberColor(value, colorPopField);
    closeColorPop();
  }

  function syncStyleFromSelection() {
    const ids = selectedIdList();
    if (!ids.length || !sheet) return;
    const row = sheet.rows.find(function (r) {
      return r.id === ids[0];
    });
    if (!row) return;
    const key = selected.key || (sheet.columns[0] && sheet.columns[0].key);
    if (!key) return;
    syncStyleBar(cellOf(row, key));
  }

  function paintSelection() {
    document.querySelectorAll("#emg-sheet tbody tr").forEach(function (tr) {
      const id = Number(tr.dataset.rowId);
      tr.classList.toggle("is-on", !!selectedRows[id]);
      tr.querySelectorAll(".emg-cell").forEach(function (input) {
        const key = input.getAttribute("data-key") || "";
        input.classList.toggle("is-sel", !!selectedCells[cellSelKey(id, key)]);
      });
    });
    syncRowButtons();
    placeFillHandle();
  }

  function applyFilterView() {
    if (!sheet) return;
    let shown = 0;
    document.querySelectorAll("#emg-sheet tbody tr").forEach(function (tr) {
      const id = Number(tr.dataset.rowId);
      const row = sheet.rows.find(function (r) {
        return r.id === id;
      });
      const ok = row ? rowMatches(row) : true;
      tr.classList.toggle("is-hidden", !ok);
      if (ok) shown++;
    });
    const node = $("emg-filter-count");
    if (node) {
      const total = sheet.rows.length;
      const active = filter.value !== "" || filter.op === "empty" || filter.op === "not_empty" || filter.key !== "";
      node.textContent = active ? shown + " of " + total + " rows" : total + " rows";
    }
  }

  function currentTargets() {
    if (!sheet) return [];
    const out = [];
    Object.keys(selectedCells).forEach(function (raw) {
      const parsed = parseSelKey(raw);
      if (!parsed) return;
      const row = sheet.rows.find(function (r) {
        return r.id === parsed.rowId;
      });
      if (row) out.push({ row: row, key: parsed.key });
    });
    if (out.length) return out;
    if (selectMode === "row") {
      selectedIdList().forEach(function (id) {
        const row = sheet.rows.find(function (r) {
          return r.id === id;
        });
        if (!row) return;
        sheet.columns.forEach(function (col) {
          out.push({ row: row, key: col.key });
        });
      });
      return out;
    }
    const row = sheet.rows.find(function (r) {
      return r.id === selected.rowId;
    });
    if (!row || !selected.key) return [];
    return [{ row: row, key: selected.key }];
  }

  function styleFromBar() {
    return {
      bg: $("emg-bg") ? $("emg-bg").value : "#ffffff",
      color: $("emg-fg") ? $("emg-fg").value : "#1d2327",
      bold: $("emg-bold") ? $("emg-bold").checked : false,
    };
  }

  function paintTarget(row, key) {
    const tr = document.querySelector('#emg-sheet tr[data-row-id="' + row.id + '"]');
    if (!tr) return;
    const input = tr.querySelector('.emg-cell[data-key="' + key + '"]');
    if (input) applyLook(input, cellOf(row, key));
  }

  function styleChange(part, skipHistory) {
    const targets = currentTargets();
    if (!targets.length) return;
    const run = function () {
      targets.forEach(function (item) {
        setCell(item.row, item.key, part);
        paintTarget(item.row, item.key);
      });
    };
    if (skipHistory) run();
    else commit(run);
  }

  function capturePaintStyle() {
    const targets = currentTargets();
    if (!targets.length) return false;
    paintStyle = cellOf(targets[0].row, targets[0].key);
    return true;
  }

  function setPaint(on, sticky) {
    paintOn = !!on;
    paintSticky = !!sticky && paintOn;
    const btn = $("emg-paint");
    if (btn) btn.classList.toggle("is-on", paintOn);
    const page = document.querySelector(".emg-page");
    if (page) page.classList.toggle("is-paint", paintOn);
  }

  function finishPaint() {
    if (!paintSticky) setPaint(false, false);
  }

  function applyPaintCells(items) {
    commit(function () {
      items.forEach(function (item) {
        setCell(item.row, item.key, {
          bg: paintStyle.bg,
          color: paintStyle.color,
          bold: paintStyle.bold,
        });
        paintTarget(item.row, item.key);
      });
    });
    finishPaint();
  }

  function applyPaintRows(rows) {
    const items = [];
    rows.forEach(function (row) {
      sheet.columns.forEach(function (col) {
        items.push({ row: row, key: col.key });
      });
    });
    applyPaintCells(items);
  }

  function focusOffset(from, rowDelta, colDelta) {
    const cells = Array.prototype.slice.call(
      document.querySelectorAll("#emg-sheet tbody tr:not(.is-hidden) .emg-cell")
    );
    const i = cells.indexOf(from);
    if (i < 0) return;
    const cols = sheet.columns.length;
    const next = i + rowDelta * cols + colDelta;
    if (cells[next]) cells[next].focus();
  }

  function moveColumn(idx, dir) {
    const next = idx + dir;
    if (next < 0 || next >= sheet.columns.length) return;
    commit(function () {
      const cols = sheet.columns;
      const tmp = cols[idx];
      cols[idx] = cols[next];
      cols[next] = tmp;
    });
    renderSheet();
  }

  function edgeSelectedRow(which) {
    const vis = visibleRows();
    const ids = vis.map(function (r) {
      return r.id;
    });
    const picked = selectedIdList()
      .map(function (id) {
        return ids.indexOf(id);
      })
      .filter(function (i) {
        return i >= 0;
      });
    if (!picked.length) return null;
    const idx = which === "first" ? Math.min.apply(null, picked) : Math.max.apply(null, picked);
    return vis[idx];
  }

  function insertRow(where) {
    if (!sheet) return;
    commit(function () {
      const row = { id: nextTempId--, sort_order: 0, cells: {} };
      if (where === "before") {
        const target = edgeSelectedRow("first");
        const i = target ? sheet.rows.findIndex(function (r) { return r.id === target.id; }) : 0;
        sheet.rows.splice(Math.max(0, i), 0, row);
      } else if (where === "after") {
        const target = edgeSelectedRow("last");
        const i = target ? sheet.rows.findIndex(function (r) { return r.id === target.id; }) : sheet.rows.length - 1;
        sheet.rows.splice(i + 1, 0, row);
      } else {
        sheet.rows.push(row);
      }
    });
    renderSheet();
  }

  function deleteSelectedRows() {
    const ids = selectedIdList();
    if (!sheet || !ids.length) return;
    if (!window.confirm("Delete " + ids.length + " selected row(s)?")) return;
    const drop = {};
    ids.forEach(function (id) {
      drop[id] = true;
    });
    commit(function () {
      sheet.rows = sheet.rows.filter(function (r) {
        return !drop[r.id];
      });
    });
    selectedRows = {};
    selectedCells = {};
    renderSheet();
  }

  function loadList() {
    return request("grids", "GET").then(function (res) {
      grids = res.grids || [];
      renderList();
      return grids;
    });
  }

  function rememberGrid(id) {
    try {
      if (id) window.localStorage.setItem(LAST_GRID_KEY, String(id));
      else window.localStorage.removeItem(LAST_GRID_KEY);
    } catch (e) {}
  }

  function lastGridId() {
    try {
      const raw = window.localStorage.getItem(LAST_GRID_KEY);
      const n = Number(raw);
      return n > 0 ? n : 0;
    } catch (e) {
      return 0;
    }
  }

  function forgetGrid(id) {
    try {
      if (Number(window.localStorage.getItem(LAST_GRID_KEY)) === Number(id)) {
        window.localStorage.removeItem(LAST_GRID_KEY);
      }
    } catch (e) {}
  }

  function openGrid(id) {
    return request("grids/get", "POST", { grid_id: id, limit: 2000 })
      .then(function (res) {
        sheet = res;
        activeId = res.grid.id;
        rememberGrid(activeId);
        selected = { rowId: 0, key: "" };
        selectedRows = {};
        selectedCells = {};
        anchor = { rowId: 0, key: "" };
        anchorRowId = 0;
        selectMode = "cell";
        setPaint(false, false);
        enableStyle(false);
        resetHistory();
        renderList();
        renderSheet();
        status("");
      })
      .catch(function (err) {
        status(err.message, "err");
      });
  }

  function download(filename, mime, b64) {
    const bin = atob(b64);
    const bytes = new Uint8Array(bin.length);
    for (let i = 0; i < bin.length; i++) bytes[i] = bin.charCodeAt(i);
    const blob = new Blob([bytes], { type: mime });
    const a = document.createElement("a");
    a.href = URL.createObjectURL(blob);
    a.download = filename;
    a.click();
    URL.revokeObjectURL(a.href);
  }

  on("emg-new", "click", function () {
    confirmLeave().then(function (ok) {
      if (!ok) return;
      const name = ($("emg-new-name").value || "").trim() || "Untitled";
      spin("emg-new", true);
      request("grids/create", "POST", { name: name })
        .then(function (res) {
          $("emg-new-name").value = "";
          return loadList().then(function () {
            return openGrid(res.grid.id);
          });
        })
        .then(function () {
          status("Grid created.", "ok");
        })
        .catch(function (err) {
          status(err.message, "err");
        })
        .then(function () {
          spin("emg-new", false);
        });
    });
  });

  on("emg-save", "click", function () {
    saveSheet();
  });
  on("emg-undo", "click", undo);
  on("emg-redo", "click", redo);

  on("emg-rename", "change", function () {
    if (!sheet) return;
    const name = $("emg-rename").value;
    commit(function () {
      sheet.grid.name = name;
    });
    renderList();
  });

  on("emg-add-col", "click", function () {
    if (!sheet) return;
    commit(function () {
      sheet.columns.push({
        id: nextTempId--,
        grid_id: sheet.grid.id,
        key: uniqueKey("column"),
        title: "Column",
        type: "text",
        width: 140,
        sort_order: sheet.columns.length,
      });
    });
    renderSheet();
  });

  on("emg-add-row", "click", function () {
    insertRow("end");
  });
  on("emg-row-before", "click", function () {
    insertRow("before");
  });
  on("emg-row-after", "click", function () {
    insertRow("after");
  });
  on("emg-del-rows", "click", function () {
    deleteSelectedRows();
  });

  on("emg-del-grid", "click", function () {
    if (!sheet) return;
    if (!window.confirm("Delete this grid?")) return;
    request("grids/delete", "POST", { grid_id: sheet.grid.id })
      .then(function () {
        forgetGrid(sheet.grid.id);
        sheet = null;
        activeId = 0;
        history = [];
        histIndex = -1;
        return loadList();
      })
      .then(function (list) {
        if (list.length) return openGrid(list[0].id);
        rememberGrid(0);
        renderSheet();
        syncHistoryUi();
        status("Grid deleted.", "ok");
      })
      .catch(function (err) {
        status(err.message, "err");
      });
  });

  on("emg-export", "click", function () {
    if (!sheet) return;
    spin("emg-export", true);
    request("export", "POST", {
      grid_id: sheet.grid.id,
      format: $("emg-export-fmt").value,
      name: sheet.grid.name,
      columns: sheet.columns,
      rows: sheet.rows,
    })
      .then(function (res) {
        download(res.filename, res.mime, res.bytes_base64);
        status("Exported.", "ok");
      })
      .catch(function (err) {
        status(err.message, "err");
      })
      .then(function () {
        spin("emg-export", false);
      });
  });

  on("emg-import-btn", "click", function () {
    const inp = $("emg-import");
    if (inp) inp.click();
  });
  on("emg-import", "change", function (ev) {
    const file = ev.target.files && ev.target.files[0];
    if (!file) return;
    confirmLeave().then(function (ok) {
      if (!ok) {
        ev.target.value = "";
        return;
      }
      const form = new FormData();
      form.append("file", file);
      form.append("filename", file.name);
      form.append("name", file.name.replace(/\.[^.]+$/, ""));
      fetch(apiRoot + "import", {
        method: "POST",
        headers: { "X-WP-Nonce": nonce },
        credentials: "same-origin",
        body: form,
      })
        .then(function (res) {
          return res.json().then(function (data) {
            if (!data || data.success === false) throw new Error((data && data.error) || "Import failed");
            return data;
          });
        })
        .then(function (res) {
          ev.target.value = "";
          return loadList().then(function () {
            return openGrid(res.grid.id);
          });
        })
        .then(function () {
          status("Imported.", "ok");
        })
        .catch(function (err) {
          status(err.message, "err");
        });
    });
  });

  on("emg-bg-btn", "click", function (ev) {
    ev.preventDefault();
    ev.stopPropagation();
    openColorPop("bg", ev.currentTarget);
  });
  on("emg-fg-btn", "click", function (ev) {
    ev.preventDefault();
    ev.stopPropagation();
    openColorPop("fg", ev.currentTarget);
  });
  on("emg-color-sv", "mousedown", function (ev) {
    ev.preventDefault();
    colorDrag = "sv";
    colorFromPoint("sv", ev.clientX, ev.clientY);
  });
  on("emg-color-hue", "mousedown", function (ev) {
    ev.preventDefault();
    colorDrag = "hue";
    colorFromPoint("hue", ev.clientX, ev.clientY);
  });
  document.addEventListener("mousemove", function (ev) {
    if (!colorDrag) return;
    colorFromPoint(colorDrag, ev.clientX, ev.clientY);
  });
  document.addEventListener("mouseup", function () {
    colorDrag = "";
  });
  on("emg-color-pop-hex", "input", function () {
    const raw = ($("emg-color-pop-hex").value || "").trim();
    if (!/^#[0-9a-fA-F]{6}$/.test(raw)) return;
    const rgb = hexToRgb(raw);
    colorPopHsv = rgbToHsv(rgb.r, rgb.g, rgb.b);
    syncColorPopUi(false);
  });
  on("emg-color-pop-hex", "keydown", function (ev) {
    if (ev.key === "Enter") {
      ev.preventDefault();
      pickColorPop();
    }
  });
  on("emg-color-pop-pick", "click", function (ev) {
    ev.preventDefault();
    pickColorPop();
  });
  on("emg-bold", "change", function () {
    styleChange({ bold: $("emg-bold").checked });
  });
  on("emg-clear-style", "click", function () {
    styleChange({ bg: "", color: "", bold: false });
    syncStyleBar({ bg: "", color: "", bold: false });
  });

  on("emg-paint", "click", function (ev) {
    if (paintOn) {
      setPaint(false, false);
      status("");
      return;
    }
    if (ev.shiftKey && currentTargets().length) {
      const part = styleFromBar();
      styleChange(part);
      status("Style applied to " + currentTargets().length + " cell(s).", "ok");
      return;
    }
    if (!capturePaintStyle()) {
      status("Select a cell or row first.", "err");
      return;
    }
    setPaint(true, false);
    status("Paint format: click a cell, Shift+click a range, Ctrl/⌘+click to add. Esc to stop.");
  });

  function readFilter() {
    filter.key = $("emg-filter-col") ? $("emg-filter-col").value : "";
    filter.op = $("emg-filter-op") ? $("emg-filter-op").value : "contains";
    filter.value = $("emg-filter-val") ? $("emg-filter-val").value : "";
    applyFilterView();
  }

  on("emg-filter-col", "change", readFilter);
  on("emg-filter-op", "change", readFilter);
  on("emg-filter-val", "input", readFilter);
  on("emg-col-pop-type", "change", function () {
    if (!sheet || colPopIdx < 0 || !sheet.columns[colPopIdx]) return;
    const next = $("emg-col-pop-type").value;
    commit(function () {
      sheet.columns[colPopIdx].type = next;
    });
    renderSheet();
  });
  on("emg-col-pop-left", "click", function () {
    if (colPopIdx < 0) return;
    moveColumn(colPopIdx, -1);
  });
  on("emg-col-pop-right", "click", function () {
    if (colPopIdx < 0) return;
    moveColumn(colPopIdx, 1);
  });
  on("emg-col-pop-del", "click", function () {
    if (!sheet || colPopIdx < 0 || !sheet.columns[colPopIdx]) return;
    if (!window.confirm("Delete this column?")) return;
    const col = sheet.columns[colPopIdx];
    commit(function () {
      sheet.columns = sheet.columns.filter(function (c) {
        return c.id !== col.id;
      });
      sheet.rows.forEach(function (row) {
        if (row.cells) delete row.cells[col.key];
      });
    });
    closeColPop();
    renderSheet();
  });
  document.addEventListener("mousedown", function (ev) {
    const colPop = $("emg-col-pop");
    if (colPop && !colPop.classList.contains("is-hidden")) {
      if (!colPop.contains(ev.target) && !(ev.target.closest && ev.target.closest(".emg-col-gear"))) {
        closeColPop();
      }
    }
    const colorPop = $("emg-color-pop");
    if (colorPop && !colorPop.classList.contains("is-hidden")) {
      if (!colorPop.contains(ev.target) && !(ev.target.closest && ev.target.closest(".emg-color-swatch"))) {
        closeColorPop();
      }
    }
  });
  const sheetWrap = $("emg-sheet-wrap");
  if (sheetWrap) {
    sheetWrap.addEventListener("scroll", closeColPop);
  }
  window.addEventListener("resize", closeColPop);

  on("emg-filter-clear", "click", function () {
    filter.key = "";
    filter.op = "contains";
    filter.value = "";
    if ($("emg-filter-col")) $("emg-filter-col").value = "";
    if ($("emg-filter-op")) $("emg-filter-op").value = "contains";
    if ($("emg-filter-val")) $("emg-filter-val").value = "";
    applyFilterView();
  });

  on("emg-debug", "change", function () {
    request("settings", "POST", { debug: $("emg-debug").checked }).catch(function (err) {
      status(err.message, "err");
    });
  });

  document.addEventListener("mousedown", function () {
    pointerSelecting = false;
  }, true);
  document.addEventListener("mouseup", function () {
    window.setTimeout(function () {
      pointerSelecting = false;
    }, 0);
  });

  document.addEventListener("copy", function (ev) {
    if (!sheet || inCopyField(ev.target) || hasOsTextSelection()) return;
    const matrix = selectionMatrix();
    if (!matrix) return;
    clip = matrix;
    ev.preventDefault();
    ev.clipboardData.setData("text/plain", matrixToTsv(matrix));
    status("Copied " + matrix.h + "×" + matrix.w + ".", "ok");
  });

  document.addEventListener("cut", function (ev) {
    if (!sheet || inCopyField(ev.target) || hasOsTextSelection()) return;
    const matrix = selectionMatrix();
    if (!matrix) return;
    clip = matrix;
    ev.preventDefault();
    ev.clipboardData.setData("text/plain", matrixToTsv(matrix));
    commit(function () {
      Object.keys(selectedCells).forEach(function (raw) {
        const parsed = parseSelKey(raw);
        if (!parsed) return;
        const row = sheet.rows.find(function (r) {
          return r.id === parsed.rowId;
        });
        if (row) setCell(row, parsed.key, { v: "", bg: "", color: "", bold: false });
      });
    });
    renderSheet();
    status("Cut " + matrix.h + "×" + matrix.w + ".", "ok");
  });

  document.addEventListener("paste", function (ev) {
    if (!sheet || inCopyField(ev.target)) return;
    const originRow = selected.rowId;
    const originKey = selected.key;
    if (!originRow || !originKey) {
      status("Click a cell to paste into.", "err");
      return;
    }
    const text = ev.clipboardData ? ev.clipboardData.getData("text/plain") : "";
    const parsed = tsvToMatrix(parseTsv(text));
    let matrix = parsed;
    if (clip && clip.h && (!parsed || !parsed.h)) {
      matrix = clip;
    } else if (clip && parsed && parsed.h === clip.h && parsed.w === clip.w) {
      matrix = {
        h: clip.h,
        w: clip.w,
        grid: clip.grid.map(function (line, r) {
          return line.map(function (cell, c) {
            const fromText = parsed.grid[r] && parsed.grid[r][c] ? parsed.grid[r][c] : null;
            if (!cell) return fromText;
            const next = Object.assign({}, cell);
            if (fromText) next.v = fromText.v;
            return next;
          });
        }),
      };
    }
    if (!matrix || !matrix.h) return;
    ev.preventDefault();
    pasteMatrix(matrix, originRow, originKey);
  });

  document.addEventListener("keydown", function (ev) {
    const meta = ev.metaKey || ev.ctrlKey;
    const typing = ev.target && (ev.target.tagName === "TEXTAREA" || (ev.target.tagName === "INPUT" && ev.target.type !== "checkbox" && ev.target.type !== "color"));
    if (meta && ev.key.toLowerCase() === "s") {
      ev.preventDefault();
      if (isDirty()) saveSheet();
    }
    if (meta && ev.key.toLowerCase() === "z") {
      ev.preventDefault();
      if (ev.shiftKey) redo();
      else undo();
      return;
    }
    if (!meta && ev.shiftKey && ev.key.toLowerCase() === "z" && !typing) {
      ev.preventDefault();
      redo();
      return;
    }
    if (meta && ev.key.toLowerCase() === "y") {
      ev.preventDefault();
      redo();
    }
    if (ev.key === "F2" && sheet && selected.rowId && selected.key && !cellEdit) {
      const tr = document.querySelector('#emg-sheet tbody tr[data-row-id="' + selected.rowId + '"]');
      const inp = tr ? tr.querySelector('.emg-cell[data-key="' + selected.key + '"]') : null;
      const col = sheet.columns.find(function (c) {
        return c.key === selected.key;
      });
      const row = sheet.rows.find(function (r) {
        return r.id === selected.rowId;
      });
      if (inp && row && col && col.type !== "bool") {
        ev.preventDefault();
        startCellEdit(row, col, inp);
        return;
      }
    }
    if (ev.key === "Escape") {
      ev.preventDefault();
      if (fillDrag) {
        document.removeEventListener("mousemove", onFillMove);
        document.removeEventListener("mouseup", onFillUp);
        document.body.classList.remove("emg-is-fill");
        fillDrag = null;
        clearFillPreview();
        placeFillHandle();
        return;
      }
      if (paintOn) setPaint(false, false);
      closeColPop();
      closeColorPop();
      clearGridSelection();
    }
  });

  function blockHistoryGestures() {
    document.documentElement.classList.add("emg-admin");
    document.addEventListener(
      "wheel",
      function (ev) {
        if (Math.abs(ev.deltaX) <= Math.abs(ev.deltaY)) return;
        ev.preventDefault();
        const wrap = $("emg-sheet-wrap");
        const main = document.querySelector(".emg-main");
        let el = wrap && wrap.contains(ev.target) ? wrap : null;
        if (!el) el = main && main.contains(ev.target) ? main : null;
        if (!el) {
          let node = ev.target;
          while (node && node !== document.body && node !== document.documentElement) {
            if (node.scrollWidth > node.clientWidth + 1) {
              el = node;
              break;
            }
            node = node.parentNode;
          }
        }
        if (!el) el = main || wrap;
        if (el) {
          el.scrollLeft += ev.deltaX;
          el.scrollTop += ev.deltaY;
        }
      },
      { passive: false, capture: true }
    );
    function stopNavButton(ev) {
      if (ev.button === 3 || ev.button === 4) {
        ev.preventDefault();
        ev.stopPropagation();
      }
    }
    document.addEventListener("mousedown", stopNavButton, true);
    document.addEventListener("mouseup", stopNavButton, true);
    document.addEventListener("auxclick", stopNavButton, true);
  }

  blockHistoryGestures();

  window.addEventListener("beforeunload", function (ev) {
    if (!isDirty()) return;
    ev.preventDefault();
    ev.returnValue = "";
  });

  request("settings", "GET")
    .then(function (res) {
      if (res.settings) $("emg-debug").checked = !!res.settings.debug;
    })
    .catch(function () {});

  on("emg-esc", "click", function () {
    clearGridSelection();
  });
  on("emg-zoom-in", "click", function () {
    setSheetZoom(sheetZoom + ZOOM_STEP);
  });
  on("emg-zoom-out", "click", function () {
    setSheetZoom(sheetZoom - ZOOM_STEP);
  });
  const sheetWrapZoom = $("emg-sheet-wrap");
  if (sheetWrapZoom) {
    sheetWrapZoom.addEventListener(
      "wheel",
      function (ev) {
        if (!(ev.ctrlKey || ev.metaKey)) return;
        ev.preventDefault();
        setSheetZoom(sheetZoom + (ev.deltaY > 0 ? -ZOOM_STEP : ZOOM_STEP));
      },
      { passive: false }
    );
  }
  try {
    const z = Number(window.localStorage.getItem(ZOOM_KEY));
    if (z) sheetZoom = clampSheetZoom(z);
  } catch (e) {}
  applySheetZoom();

  renderPalette();
  bindPaletteSwipe();

  loadList()
    .then(function (list) {
      if (!list.length) {
        renderSheet();
        return;
      }
      const last = lastGridId();
      const found = last && list.some(function (g) {
        return Number(g.id) === last;
      });
      return openGrid(found ? last : list[0].id);
    })
    .catch(function (err) {
      status(err.message, "err");
    });
})();
