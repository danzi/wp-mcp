(function () {
  function isContextInvalidated(err) {
    const msg = err && (err.message || String(err)) || "";
    return /Extension context invalidated/i.test(msg) || /context invalidated/i.test(msg);
  }

  function send(type, payload) {
    return new Promise((resolve, reject) => {
      try {
        if (!chrome.runtime || !chrome.runtime.id) {
          reject(new Error("Extension context invalidated"));
          return;
        }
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
      } catch (e) {
        reject(e instanceof Error ? e : new Error(String(e)));
      }
    });
  }

  function markCopied(btn) {
    if (!btn) return;
    const prev = btn.getAttribute("data-copy-label") || btn.textContent;
    btn.setAttribute("data-copy-label", prev);
    btn.textContent = "Copied";
    btn.classList.add("fh-btn-copied");
    clearTimeout(btn._copiedTimer);
    btn._copiedTimer = setTimeout(() => {
      btn.textContent = btn.getAttribute("data-copy-label") || prev;
      btn.classList.remove("fh-btn-copied");
    }, 1400);
  }

  function copyText(text, btn) {
    const value = text == null ? "" : String(text);
    return navigator.clipboard.writeText(value).then(() => {
      markCopied(btn);
      setStatus("Copied", "ok");
    }).catch(() => {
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
    btn._copiedTimer = setTimeout(() => {
      btn.textContent = btn.getAttribute("data-copy-label") || prev;
      btn.classList.remove("fh-btn-copied");
    }, 1400);
  }

  const PIN_LINK_KEYS = ["link", "url", "website", "pin_link", "pin_url", "source_url", "href"];
  const PIN_TAG_KEYS = ["tags", "tag", "topics", "tagged_topics", "pin_tags"];

  const PIN_CREATE_FIELDS = [
    {
      key: "title",
      label: "Title",
      kind: "input",
      selectors: ["#storyboard-selector-title"],
    },
    {
      key: "description",
      label: "Description",
      kind: "draft",
      selectors: [
        "#dweb-comment-editor-container [aria-label='Describe your Pin']",
        "#dweb-comment-editor-container .public-DraftEditor-content[contenteditable='true']",
        "#mweb-comment-editor-container .public-DraftEditor-content[contenteditable='true']",
      ],
    },
    {
      key: "link",
      label: "Link",
      kind: "input",
      selectors: ["#WebsiteField"],
    },
    {
      key: "tags",
      label: "Tagged topics",
      kind: "input",
      selectors: ["#combobox-storyboard-interest-tags"],
    },
  ];

  function pageQuery(selectors) {
    const list = Array.isArray(selectors) ? selectors : [selectors];
    for (let i = 0; i < list.length; i++) {
      const nodes = document.querySelectorAll(list[i]);
      for (let j = 0; j < nodes.length; j++) {
        const n = nodes[j];
        if (n.closest && n.closest(".fh-root, .wfh-root")) continue;
        return n;
      }
    }
    return null;
  }

  function setNativeValue(el, value) {
    const text = value == null ? "" : String(value);
    if (!el) return false;
    const proto = el.tagName === "TEXTAREA" ? HTMLTextAreaElement.prototype : HTMLInputElement.prototype;
    const desc = Object.getOwnPropertyDescriptor(proto, "value");
    if (desc && desc.set) desc.set.call(el, text);
    else el.value = text;
    el.dispatchEvent(new Event("input", { bubbles: true }));
    el.dispatchEvent(new Event("change", { bubbles: true }));
    return true;
  }

  function fireSyntheticPaste(el, text) {
    const dt = new DataTransfer();
    dt.setData("text/plain", text);
    let ev;
    try {
      ev = new ClipboardEvent("paste", {
        bubbles: true,
        cancelable: true,
        composed: true,
        clipboardData: dt,
      });
    } catch (e) {
      ev = new Event("paste", { bubbles: true, cancelable: true, composed: true });
    }
    try {
      if (!ev.clipboardData) Object.defineProperty(ev, "clipboardData", { value: dt });
    } catch (e2) {}
    el.dispatchEvent(ev);
  }

  function fillDraftEditor(el, value) {
    const text = value == null ? "" : String(value);
    if (!el) return Promise.resolve(false);
    el.focus();
    document.execCommand("selectAll", false, null);
    if (!text) {
      document.execCommand("delete", false, null);
      return Promise.resolve(true);
    }
    // One paste only (same path as Ctrl+V). Extra insertText/Range desyncs Draft UI.
    return navigator.clipboard.writeText(text).then(function () {
      el.focus();
      document.execCommand("selectAll", false, null);
      if (!document.execCommand("paste")) fireSyntheticPaste(el, text);
    }).catch(function () {
      el.focus();
      document.execCommand("selectAll", false, null);
      fireSyntheticPaste(el, text);
    }).then(function () {
      return true;
    });
  }

  function setPinField(el, field, value) {
    if (!el || !field) return Promise.resolve(false);
    if (field.kind === "draft") return fillDraftEditor(el, value);
    el.focus();
    setNativeValue(el, value);
    return Promise.resolve(true);
  }

  function rowLink(row) {
    for (let i = 0; i < PIN_LINK_KEYS.length; i++) {
      const v = cellValue(row, PIN_LINK_KEYS[i]).trim();
      if (v) return v;
    }
    return "";
  }

  function rowTags(row) {
    for (let i = 0; i < PIN_TAG_KEYS.length; i++) {
      const v = cellValue(row, PIN_TAG_KEYS[i]).trim();
      if (v) return v;
    }
    return "";
  }

  function pinCreateValue(row, key) {
    if (key === "title") return cellValue(row, state.settings.titleField || "title");
    if (key === "description") return cellValue(row, state.settings.descriptionField || "description");
    if (key === "link") return rowLink(row);
    if (key === "tags") return rowTags(row);
    return cellValue(row, key);
  }

  function pinFieldByKey(name) {
    for (let i = 0; i < PIN_CREATE_FIELDS.length; i++) {
      if (PIN_CREATE_FIELDS[i].key === name) return PIN_CREATE_FIELDS[i];
    }
    return null;
  }

  function pinFieldForGridKey(key) {
    const k = String(key || "");
    const titleKey = state.settings.titleField || "title";
    const descKey = state.settings.descriptionField || "description";
    if (k === titleKey || k === "title") return pinFieldByKey("title");
    if (k === descKey || k === "description") return pinFieldByKey("description");
    if (PIN_LINK_KEYS.indexOf(k) >= 0) return pinFieldByKey("link");
    if (PIN_TAG_KEYS.indexOf(k) >= 0) return pinFieldByKey("tags");
    return null;
  }

  async function pasteOnePinField(row, field, btn) {
    if (!field) return false;
    const node = pageQuery(field.selectors);
    if (!node) {
      setStatus(field.label + " — no such element (" + field.selectors[0] + ")", "err");
      return false;
    }
    await setPinField(node, field, pinCreateValue(row, field.key));
    setStatus("Pasted " + field.label, "ok");
    markAction(btn, "Pasted");
    return true;
  }

  function waitMs(ms) {
    return new Promise((resolve) => setTimeout(resolve, ms));
  }

  async function pastePinCreate(row, btn) {
    const missing = [];
    const filled = [];
    const order = ["title", "link", "tags", "description"];
    for (let i = 0; i < order.length; i++) {
      const field = pinFieldByKey(order[i]);
      if (!field) continue;
      const node = pageQuery(field.selectors);
      if (!node) {
        missing.push(field.label + " — no such element (" + field.selectors[0] + ")");
        continue;
      }
      await setPinField(node, field, pinCreateValue(row, field.key));
      filled.push(field.label);
      await waitMs(40);
    }
    if (missing.length) {
      setStatus(missing.join("; ") + (filled.length ? " · filled " + filled.join(", ") : ""), filled.length ? "wait" : "err");
    } else {
      setStatus("Pasted into Pinterest: " + filled.join(", "), "ok");
      markAction(btn, "Pasted");
    }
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
    setStatus("Save as…", "wait");
    send("DOWNLOAD_SAVE_AS", {
      url: url,
      filename: fileNameFromUrl(url, filenameHint),
    })
      .then(() => {
        setStatus("Save dialog opened", "ok");
        markAction(btn, "Saving");
      })
      .catch((e) => {
        setStatus(e.message, "err");
      });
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

  /** cell value from row.cells[key].v */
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

  function formatValue(val) {
    if (val == null) return "";
    if (typeof val === "object") {
      try { return JSON.stringify(val); } catch (_) { return String(val); }
    }
    return String(val);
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

  function loadGridSettings() {
    return chrome.storage.local.get([
      "gridAnchorField",
      "gridAnchorOp",
      "gridAnchorValue",
      "gridWindowBefore",
      "gridWindowAfter",
      "gridThumbField",
      "gridTitleField",
      "gridDescriptionField",
      "gridDisplayFields",
      "gridSearchColumns",
      "gridListPerPage",
      "gridEditableFields",
      "gridSelectedTable",
      "panelRefreshSec",
    ]).then((d) => {
      if (d.gridAnchorField != null) state.settings.anchorField = String(d.gridAnchorField);
      if (d.gridAnchorOp != null) state.settings.anchorOp = String(d.gridAnchorOp);
      if (d.gridAnchorValue != null) state.settings.anchorValue = String(d.gridAnchorValue);
      if (d.gridWindowBefore != null) state.settings.windowBefore = Math.max(0, Number(d.gridWindowBefore) || 0);
      if (d.gridWindowAfter != null) state.settings.windowAfter = Math.max(0, Number(d.gridWindowAfter) || 0);
      if (d.gridThumbField != null) state.settings.thumbField = String(d.gridThumbField);
      if (d.gridTitleField != null) state.settings.titleField = String(d.gridTitleField);
      if (d.gridDescriptionField != null) state.settings.descriptionField = String(d.gridDescriptionField);
      if (Array.isArray(d.gridDisplayFields)) state.settings.displayFields = d.gridDisplayFields.map(String);
      if (Array.isArray(d.gridSearchColumns)) {
        state.settings.searchColumns = d.gridSearchColumns.map(String);
      } else if (typeof d.gridSearchColumns === "string" && d.gridSearchColumns.trim()) {
        state.settings.searchColumns = d.gridSearchColumns.split(/[\n,]+/).map((s) => s.trim()).filter(Boolean);
      }
      if (d.gridListPerPage != null) state.settings.listPerPage = Math.max(10, Math.min(2000, Number(d.gridListPerPage) || 500));
      if (Array.isArray(d.gridEditableFields)) state.settings.editableFields = d.gridEditableFields.map(String);
      if (d.gridSelectedTable != null) state.tableId = String(d.gridSelectedTable || "");
      state.refreshSec = Math.max(0, Number(d.panelRefreshSec) || 0);
      state.query.limit = state.settings.listPerPage;
    });
  }

  function columnKeys() {
    const fromSettings = (state.settings.displayFields || []).map(String).filter(Boolean);
    const fromCols = (state.columns || []).map((c) => String(c.key || "")).filter(Boolean);
    const seen = {};
    const out = [];
    function push(k) {
      if (!k || seen[k]) return;
      // normalize legacy post_id -> id
      if (k === "post_id") k = "id";
      if (seen[k]) return;
      seen[k] = true;
      out.push(k);
    }
    // id always first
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
    const shell = window.__WGH_SHELL__;
    if (shell && shell.body) return shell.body;
    return null;
  }

  function resetBodyScroll() {
    const box = getScrollParent();
    if (box) box.scrollTop = 0;
  }

  /** Scroll modal body so anchor row is visible — never document/page */
  function scrollToAnchor() {
    if (!ui || !ui.list) return false;
    const node = ui.list.querySelector(".wfh-anchor-row");
    const box = getScrollParent();
    if (!node || !box) return false;
    // only when list view is active and modal open
    if (state.view !== "list") return false;
    if (window.__WGH_SHELL__ && window.__WGH_SHELL__.isOpen && !window.__WGH_SHELL__.isOpen()) return false;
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
    if (window.__WGH_SHELL__ && window.__WGH_SHELL__.isOpen && !window.__WGH_SHELL__.isOpen()) return;
    // wait a frame so layout is ready after modal display
    requestAnimationFrame(() => {
      requestAnimationFrame(() => {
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

    rows.forEach((row, i) => {
      const globalIdx = globalFrom + i;
      const isAnchor = globalIdx === state.anchorIndex;
      const doneOn = isDoneRow(row);
      let rowCls = "wfh-post-row";
      if (isAnchor) rowCls += " wfh-anchor-row";
      if (doneOn) rowCls += " wfh-done-row";
      const item = el("div", rowCls);
      item.setAttribute("data-row-id", String(row.id || ""));
      item.addEventListener("click", () => openSelected(row));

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
      // list: only mapped basics (title / desc / thumb) + status chips
      main.appendChild(meta);
      left.appendChild(main);
      item.appendChild(left);

      const actions = el("div", "wfh-post-actions");
      const copyBtn = el("button", "fh-btn fh-btn-ghost fh-btn-xs", "Copy");
      copyBtn.type = "button";
      copyBtn.addEventListener("click", (e) => {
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
    // do not scroll here — focus runs once when modal opens (tryFocusAnchorOnce)
  }

  function isEditable(key) {
    return (state.settings.editableFields || []).indexOf(key) >= 0;
  }

  function buildCopyAll(row) {
    const fields = columnKeys();
    const lines = [];
    fields.forEach((key) => {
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
    back.addEventListener("click", () => {
      state.view = "list";
      state.selected = null;
      syncView();
      // refresh list when returning from detail (DB may have changed)
      loadPosts(false);
    });
    head.appendChild(back);
    head.appendChild(el("div", "wfh-detail-title", rowTitle(row)));
    const copyAll = el("button", "fh-btn fh-btn-primary fh-btn-xs", "Copy all");
    copyAll.type = "button";
    copyAll.addEventListener("click", () => copyText(buildCopyAll(row), copyAll));
    head.appendChild(copyAll);
    const pastePin = el("button", "fh-btn fh-btn-ghost fh-btn-xs", "Paste");
    pastePin.type = "button";
    pastePin.title = "Fill Pinterest create Title / Description / Link";
    pastePin.addEventListener("click", () => pastePinCreate(row, pastePin));
    head.appendChild(pastePin);
    wrap.appendChild(head);

    const thumbKey = state.settings.thumbField;
    if (thumbKey) {
      const url = cellValue(row, thumbKey);
      const t = el("div", "wfh-detail-thumb");
      const lab = el("div", "wfh-field-label", "featured (" + thumbKey + ")");
      const copyFeat = el("button", "fh-btn fh-btn-ghost fh-btn-xs", "Copy");
      copyFeat.type = "button";
      copyFeat.title = "Copy path";
      copyFeat.addEventListener("click", (e) => {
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
        saveAs.title = "Save image as…";
        saveAs.addEventListener("click", (e) => {
          e.stopPropagation();
          saveImageAs(url, rowTitle(row), saveAs);
        });
        frame.appendChild(saveAs);
        t.appendChild(frame);
      }
      wrap.appendChild(t);
    }

    // ordered fields: id first, settings order, then remaining columns (no dups)
    const keys = columnKeys();

    keys.forEach((key) => {
      const block = el("div", "wfh-field");
      const label = el("div", "wfh-field-label", key);
      const actions = el("div", "wfh-field-actions");
      const copyBtn = el("button", "fh-btn fh-btn-ghost fh-btn-xs", "Copy");
      copyBtn.type = "button";
      const val = key === "id" ? String(row.id || "") : cellValue(row, key);
      copyBtn.addEventListener("click", () => copyText(val, copyBtn));
      actions.appendChild(copyBtn);
      const pinField = pinFieldForGridKey(key);
      if (pinField) {
        const pasteBtn = el("button", "fh-btn fh-btn-ghost fh-btn-xs", "Paste");
        pasteBtn.type = "button";
        pasteBtn.title = "Paste into Pinterest " + pinField.label;
        pasteBtn.addEventListener("click", () => pasteOnePinField(row, pinField, pasteBtn));
        actions.appendChild(pasteBtn);
      }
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
        saveBtn.addEventListener("click", async () => {
          try {
            setStatus("Saving…", "wait");
            const body = {};
            body[key] = input.value;
            const saved = await send("PATCH_CELLS", {
              grid_id: Number(state.tableId),
              row_id: row.id,
              fields: body,
            });
            if (saved && saved.cells) {
              state.selected = Object.assign({}, row, saved);
            } else {
              if (!state.selected.cells) state.selected.cells = {};
              state.selected.cells[key] = { v: input.value };
            }
            const id = Number(row.id);
            state.allRows = state.allRows.map((r) =>
              Number(r.id) === id ? Object.assign({}, r, state.selected) : r
            );
            // recompute window when anchor field or done changes
            const anchorKey = state.settings.anchorField || "done";
            if (key === anchorKey || key === "done") {
              state.windowRows = computeWindow(state.allRows);
            } else {
              state.windowRows = computeWindow(state.allRows);
            }
            setStatus("Saved " + key, "ok");
            // refresh detail + keep selection
            renderFields();
          } catch (e) {
            setStatus(e.message, "err");
          }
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

  async function resolveTable() {
    const res = await send("LIST_GRIDS");
    const tables = Array.isArray(res.tables) ? res.tables : [];
    state.tables = tables;

    if (ui && ui.tableSelect) {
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
        chrome.storage.local.set({ gridSelectedTable: state.tableId });
      } else {
        sel.disabled = false;
        tables.forEach((t) => sel.appendChild(new Option(t.name, t.id)));
        const remembered = state.tableId;
        const exists = tables.some((t) => t.id === remembered);
        if (exists) {
          sel.value = remembered;
        } else {
          sel.value = tables[0].id;
          state.tableId = tables[0].id;
          chrome.storage.local.set({ gridSelectedTable: state.tableId });
        }
      }
      if (ui.tableWrap) {
        ui.tableWrap.style.display = tables.length === 0 ? "none" : "block";
      }
    } else if (tables.length === 1) {
      state.tableId = tables[0].id;
      chrome.storage.local.set({ gridSelectedTable: state.tableId });
    } else if (tables.length > 1 && !state.tableId) {
      state.tableId = tables[0].id;
    }
  }

  async function loadPosts(quiet) {
    const token = ++state.loadToken;
    if (!quiet) setStatus("Loading…", "wait");
    try {
      await loadGridSettings();
      await resolveTable();
      if (!state.tableId) {
        setStatus("Нет гридов (admin.php?page=emg-grids)", "err");
        state.allRows = [];
        state.windowRows = [];
        renderList();
        return;
      }
      const res = await send("GET_GRID", {
        query: {
          grid_id: Number(state.tableId),
          search: state.query.search,
          search_columns: state.settings.searchColumns,
          limit: state.settings.listPerPage,
          offset: 0,
        },
      });
      if (token !== state.loadToken) return;
      state.columns = Array.isArray(res.columns) ? res.columns : [];
      // merge new column keys into display list (keep order, no dups, id first)
      const merged = columnKeys();
      if (merged.join(",") !== (state.settings.displayFields || []).join(",")) {
        state.settings.displayFields = merged;
        chrome.storage.local.set({ gridDisplayFields: merged });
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
        const fresh = rows.find((r) => Number(r.id) === id);
        if (fresh) state.selected = fresh;
        renderFields();
      }
      setStatus("Loaded " + rows.length + (state.total > rows.length ? " / " + state.total : "") + " · grid #" + state.tableId, "ok");
    } catch (e) {
      if (token !== state.loadToken) return;
      if (isContextInvalidated(e)) {
        stopPoll();
        setStatus("Расширение обновлено — обновите страницу (F5)", "err");
        return;
      }
      setStatus(e.message, "err");
    }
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
    state.pollTimer = setInterval(() => loadPosts(true), sec * 1000);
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

    function applyQueryAndLoad() {
      state.query.search = search.value.trim();
      loadPosts(false);
    }

    let searchTimer = null;
    search.addEventListener("input", () => {
      clearTimeout(searchTimer);
      searchTimer = setTimeout(applyQueryAndLoad, 400);
    });
    reloadBtn.addEventListener("click", () => loadPosts(false));
    tableSelect.addEventListener("change", () => {
      state.tableId = tableSelect.value;
      chrome.storage.local.set({ gridSelectedTable: state.tableId });
      state.view = "list";
      state.selected = null;
      state.didFocusAnchor = false;
      syncView();
      loadPosts(false);
    });

    state.didFocusAnchor = false;
    loadPosts(false).then(() => startPoll());
  }

  function boot() {
    const shell = window.__WGH_SHELL__;
    if (!shell || !shell.body) {
      setTimeout(boot, 50);
      return;
    }
    buildUI(shell.body);
    if (typeof shell.onOpen === "function") {
      shell.onOpen(() => {
        // refresh list every time panel is opened (DB may have changed while page is open)
        state.didFocusAnchor = false;
        loadPosts(false).then(() => {
          tryFocusAnchorOnce();
        });
      });
    }
    // if already open (fabMode hidden), focus once data is ready
    if (shell.isOpen && shell.isOpen()) {
      tryFocusAnchorOnce();
    }
    if (shell.reconnectBtn) {
      shell.reconnectBtn.addEventListener("click", () => loadPosts(false));
    }
    chrome.storage.onChanged.addListener((changes, area) => {
      if (area !== "local") return;
      const gridKeys = [
        "gridAnchorField", "gridAnchorOp", "gridAnchorValue",
        "gridWindowBefore", "gridWindowAfter", "gridThumbField",
        "gridTitleField", "gridDescriptionField",
        "gridDisplayFields", "gridSearchColumns", "gridListPerPage",
        "gridEditableFields", "gridSelectedTable", "panelRefreshSec",
      ];
      if (gridKeys.some((k) => changes[k])) {
        loadGridSettings().then(() => {
          loadPosts(true);
          startPoll();
        });
      }
    });
  }

  boot();
})();
