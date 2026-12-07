(function () {
  const $ = (id) => document.getElementById(id);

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

  document.querySelectorAll(".tabs button").forEach((btn) => {
    btn.addEventListener("click", () => {
      document.querySelectorAll(".tabs button").forEach((b) => b.classList.remove("active"));
      document.querySelectorAll(".tab").forEach((t) => t.classList.remove("active"));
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
      "gridDisplayFields", "gridSearchColumns", "gridEditableFields",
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

    $("gridAnchorField").value = d.gridAnchorField != null ? d.gridAnchorField : "done";
    $("gridAnchorOp").value = d.gridAnchorOp || "eq";
    $("gridAnchorValue").value = d.gridAnchorValue != null ? d.gridAnchorValue : "1";
    $("gridWindowBefore").value = d.gridWindowBefore != null ? d.gridWindowBefore : 5;
    $("gridWindowAfter").value = d.gridWindowAfter != null ? d.gridWindowAfter : 5;
    $("gridThumbField").value = d.gridThumbField != null ? d.gridThumbField : "pin_image_url";
    $("gridTitleField").value = d.gridTitleField != null ? d.gridTitleField : "title";
    $("gridDescriptionField").value = d.gridDescriptionField != null ? d.gridDescriptionField : "description";
    $("gridDisplayFields").value = Array.isArray(d.gridDisplayFields)
      ? d.gridDisplayFields.join(", ")
      : String(d.gridDisplayFields || "id, title, description, done, pin_image_url");
    $("gridSearchColumns").value = Array.isArray(d.gridSearchColumns)
      ? d.gridSearchColumns.join(", ")
      : String(d.gridSearchColumns || "title, description");
    $("gridEditableFields").value = Array.isArray(d.gridEditableFields)
      ? d.gridEditableFields.join(", ")
      : String(d.gridEditableFields || "done");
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
    persist({
      gridAnchorField: $("gridAnchorField").value.trim() || "done",
      gridAnchorOp: $("gridAnchorOp").value,
      gridAnchorValue: $("gridAnchorValue").value,
      gridWindowBefore: Math.max(0, Number($("gridWindowBefore").value) || 0),
      gridWindowAfter: Math.max(0, Number($("gridWindowAfter").value) || 0),
      gridThumbField: $("gridThumbField").value.trim(),
      gridTitleField: $("gridTitleField").value.trim() || "title",
      gridDescriptionField: $("gridDescriptionField").value.trim(),
      gridDisplayFields: parseList($("gridDisplayFields").value),
      gridSearchColumns: parseList($("gridSearchColumns").value),
      gridEditableFields: parseList($("gridEditableFields").value),
      gridListOrder: $("gridListOrder").value,
      gridListPerPage: Math.max(10, Math.min(200, Number($("gridListPerPage").value) || 100)),
    });
  }

  [
    "gridAnchorField", "gridAnchorOp", "gridAnchorValue",
    "gridWindowBefore", "gridWindowAfter",
    "gridThumbField", "gridTitleField", "gridDescriptionField",
    "gridDisplayFields", "gridSearchColumns", "gridEditableFields",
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
      setStatus("Saved.", true);
    } catch (e) {
      setStatus(e.message, false);
    }
  });

  $("test").addEventListener("click", async () => {
    try {
      setStatus("Checking…");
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
      let line = "OK. easy-mcp-grids · grids: " + (r.grids_count != null ? r.grids_count : grids.length);
      if (grids.length) line += " — " + grids.map((g) => (g.name || g.id)).join(", ");
      setStatus(line, true);
    } catch (e) {
      setStatus(e.message, false);
    }
  });

  load().catch((e) => setStatus(e.message, false));
})();
