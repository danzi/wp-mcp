(function () {
  const root = window.EMIS || {};
  const apiRoot = String(root.root || "");
  const nonce = String(root.nonce || "");
  let catalog = null;
  let settings = null;
  let genSize = "";
  let histKind = "all";
  let histPage = 1;
  let libPage = 1;
  let libSearch = "";

  function $(id) {
    return document.getElementById(id);
  }

  function on(id, ev, fn) {
    const node = $(id);
    if (node) node.addEventListener(ev, fn);
  }

  function status(text, kind) {
    const node = $("emis-status");
    if (!node) return;
    node.textContent = text || "";
    node.className = "emis-status" + (kind ? " is-" + kind : "");
  }

  function busy(id, on) {
    const node = $(id);
    if (!node) return;
    node.classList.toggle("is-busy", !!on);
  }

  function spinBtn(node, on) {
    if (!node) return;
    node.classList.toggle("is-busy", !!on);
    if (node.tagName === "BUTTON" || node.tagName === "INPUT") {
      node.disabled = !!on;
    }
    if (on) {
      node.setAttribute("aria-busy", "true");
    } else {
      node.removeAttribute("aria-busy");
    }
  }

  function libBusy(on) {
    busy("wp-media-grid", on);
    const grid = $("wp-media-grid");
    if (!grid) return;
    spinBtn(grid.querySelector(".delete-selected-button"), on);
    spinBtn($("emis-lib-apply-native"), on);
    spinBtn($("emis-lib-apply"), on);
  }

  function savePrefs(payload) {
    return request("settings", "POST", payload).then(function (res) {
      if (res.settings) settings = res.settings;
      return res;
    });
  }

  function syncHistDelete() {
    const btn = $("emis-hist-delete");
    if (!btn) return;
    const n = selectedIds(".emis-hist-id").length;
    btn.classList.toggle("is-hidden", n === 0);
    const boxes = document.querySelectorAll(".emis-hist-id");
    const all = $("emis-hist-all");
    if (all && boxes.length) {
      all.checked = n === boxes.length;
    }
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

  function requestFile(path, form) {
    return fetch(apiRoot + path, {
      method: "POST",
      headers: { "X-WP-Nonce": nonce },
      credentials: "same-origin",
      body: form,
    }).then(function (res) {
      return res.json().then(function (data) {
        if (!data || data.success === false) {
          throw new Error((data && data.error) || "Request failed");
        }
        return data;
      });
    });
  }

  function fillSelect(node, items, valueKey, labelKey, current) {
    node.innerHTML = "";
    items.forEach(function (item) {
      const opt = document.createElement("option");
      opt.value = item[valueKey];
      const price = item.price_label ? " (" + item.price_label + ")" : "";
      opt.textContent = (item[labelKey] || item[valueKey]) + price;
      if (String(item[valueKey]) === String(current)) opt.selected = true;
      node.appendChild(opt);
    });
  }

  function pipeFrom(prefix) {
    return {
      strip_meta: $(prefix + "-strip") ? $(prefix + "-strip").checked : true,
      unify: $(prefix + "-unify") ? $(prefix + "-unify").checked : true,
      rename_file: $(prefix + "-rename") ? $(prefix + "-rename").checked : false,
    };
  }

  function syncPipeFlags() {
    const view = settings || {};
    const pipes = view.pipelines || {};
    const map = {
      pick: { ch: "pick", strip: "pick_strip_meta", unify: "pick_unify", rename: "pick_rename_file" },
      gen: { ch: "generate", strip: "generate_strip_meta", unify: "generate_unify", rename: "generate_rename_file" },
      lib: { ch: "library", strip: "library_strip_meta", unify: "library_unify", rename: "library_rename_file" },
    };
    Object.keys(map).forEach(function (prefix) {
      const keys = map[prefix];
      const block = pipes[keys.ch] || {};
      const strip = $("emis-" + prefix + "-strip");
      const unify = $("emis-" + prefix + "-unify");
      const rename = $("emis-" + prefix + "-rename");
      const stripVal = block.strip_meta != null ? block.strip_meta : view[keys.strip];
      const unifyVal = block.unify != null ? block.unify : view[keys.unify];
      const renameVal = block.rename_file != null ? block.rename_file : view[keys.rename];
      if (strip) strip.checked = stripVal != null ? !!stripVal : true;
      if (unify) unify.checked = unifyVal != null ? !!unifyVal : true;
      if (rename) rename.checked = !!renameVal;
    });
  }

  function bindPipePrefs() {
    const map = {
      pick: { strip: "pick_strip_meta", unify: "pick_unify", rename: "pick_rename_file" },
      gen: { strip: "generate_strip_meta", unify: "generate_unify", rename: "generate_rename_file" },
      lib: { strip: "library_strip_meta", unify: "library_unify", rename: "library_rename_file" },
    };
    Object.keys(map).forEach(function (prefix) {
      const keys = map[prefix];
      function persist() {
        const payload = {};
        payload[keys.strip] = $("emis-" + prefix + "-strip")
          ? $("emis-" + prefix + "-strip").checked
          : true;
        payload[keys.unify] = $("emis-" + prefix + "-unify")
          ? $("emis-" + prefix + "-unify").checked
          : true;
        payload[keys.rename] = $("emis-" + prefix + "-rename")
          ? $("emis-" + prefix + "-rename").checked
          : false;
        savePrefs(payload).catch(function () {});
      }
      on("emis-" + prefix + "-strip", "change", persist);
      on("emis-" + prefix + "-unify", "change", persist);
      on("emis-" + prefix + "-rename", "change", persist);
    });
  }

  function num(id, fallback) {
    const node = $(id);
    if (!node) return fallback;
    const n = Number(node.value);
    return isNaN(n) ? fallback : n;
  }

  function providerOf(slug) {
    const list = (catalog && catalog.generate) || [];
    for (let i = 0; i < list.length; i += 1) {
      if (list[i].slug === slug) return list[i];
    }
    return list[0] || null;
  }

  function renderSizes(provider) {
    const wrap = $("emis-gen-sizes");
    if (!wrap) return;
    wrap.innerHTML = "";
    const sizes = (provider && provider.sizes) || [];
    if (!genSize && sizes[0]) genSize = sizes[0].id;
    sizes.forEach(function (card) {
      const btn = document.createElement("button");
      btn.type = "button";
      btn.className = "emis-size" + (card.id === genSize ? " is-on" : "");
      btn.setAttribute("data-size", card.id);
      const box = document.createElement("span");
      box.className = "emis-size__box";
      box.style.width = "72px";
      box.style.aspectRatio = String(card.ratio_w) + " / " + String(card.ratio_h);
      const lab = document.createElement("span");
      lab.className = "emis-size__label";
      lab.textContent = card.label + "\n" + card.caption;
      btn.appendChild(box);
      btn.appendChild(lab);
      btn.addEventListener("click", function () {
        genSize = card.id;
        wrap.querySelectorAll(".emis-size").forEach(function (el) {
          el.classList.toggle("is-on", el.getAttribute("data-size") === genSize);
        });
        savePrefs({ generate_size: genSize }).catch(function () {});
      });
      wrap.appendChild(btn);
    });
  }

  function onProviderChange() {
    if (!$("emis-gen-provider")) return;
    const slug = $("emis-gen-provider").value;
    const provider = providerOf(slug);
    fillSelect($("emis-gen-model"), (provider && provider.models) || [], "slug", "label", settings && settings.generate_model);
    const valid = ((provider && provider.sizes) || []).some(function (s) {
      return s.id === genSize;
    });
    if (!valid) genSize = settings && settings.generate_size ? settings.generate_size : "";
    renderSizes(provider);
  }

  function renderMediaPreview(host, res) {
    host.innerHTML = "";
    if (!res || !res.url) return;
    const img = document.createElement("img");
    img.src = res.large_url || res.url;
    img.alt = res.title || res.prompt || "";
    host.appendChild(img);
    const meta = document.createElement("p");
    meta.className = "description";
    const id = res.media_id || res.attachment_id || "";
    meta.textContent = id ? "media_id " + id + " · " + (res.url || "") : res.url || "";
    host.appendChild(meta);
  }

  function renderPick(items) {
    const grid = $("emis-pick-grid");
    if (!grid) return;
    grid.innerHTML = "";
    (items || []).forEach(function (item) {
      const fig = document.createElement("figure");
      fig.className = "emis-card";
      const img = document.createElement("img");
      img.src = item.thumb || item.url;
      img.alt = item.title || "";
      const cap = document.createElement("figcaption");
      cap.textContent = (item.title || item.credit || "").slice(0, 80);
      const btn = document.createElement("button");
      btn.type = "button";
      btn.className = "button button-small";
      btn.textContent = "Save to media";
      btn.addEventListener("click", function () {
        if (btn.disabled) return;
        status("Saving…", "wait");
        spinBtn(btn, true);
        fig.classList.add("is-busy");
        const flags = pipeFrom("emis-pick");
        request("save-to-media", "POST", {
          url: item.url,
          title: item.title || "",
          alt: item.title || "",
          source: item.source || "",
          strip_meta: flags.strip_meta,
          unify: flags.unify,
          rename_file: flags.rename_file,
        })
          .then(function (res) {
            spinBtn(btn, false);
            fig.classList.remove("is-busy");
            status((res.message || "Saved") + (res.media_id ? " media_id " + res.media_id : ""), "ok");
          })
          .catch(function (err) {
            spinBtn(btn, false);
            fig.classList.remove("is-busy");
            status(err.message, "err");
          });
      });
      fig.appendChild(img);
      fig.appendChild(cap);
      fig.appendChild(btn);
      grid.appendChild(fig);
    });
  }

  function formatWhen(iso) {
    const d = new Date(iso || "");
    if (isNaN(d.getTime())) return iso || "";
    const pad = function (n) {
      return String(n).padStart(2, "0");
    };
    return (
      pad(d.getDate()) +
      "." +
      pad(d.getMonth() + 1) +
      "." +
      d.getFullYear() +
      "  " +
      pad(d.getHours()) +
      ":" +
      pad(d.getMinutes())
    );
  }

  function kindLabel(kind) {
    if (kind === "pick") return "Pick";
    if (kind === "generate") return "Generate";
    if (kind === "save") return "Save to media";
    if (kind === "upload") return "Upload";
    if (kind === "apply") return "Library apply";
    return kind || "—";
  }

  function fact(label, value) {
    if (value == null || value === "") return null;
    const span = document.createElement("span");
    const b = document.createElement("b");
    b.textContent = label + ": ";
    span.appendChild(b);
    span.appendChild(document.createTextNode(String(value)));
    return span;
  }

  function selectedIds(selector) {
    const ids = [];
    document.querySelectorAll(selector).forEach(function (inp) {
      if (inp.checked && inp.value) ids.push(inp.value);
    });
    return ids;
  }

  function mediaManageFrame() {
    if (!window.wp || !wp.media) return null;
    if (wp.media.frames && wp.media.frames.browse) return wp.media.frames.browse;
    if (wp.media.frame) return wp.media.frame;
    return null;
  }

  function selectedWpMediaIds() {
    const ids = [];
    const seen = {};
    function add(raw) {
      const id = Number(raw);
      if (!id || seen[id]) return;
      seen[id] = true;
      ids.push(id);
    }
    const frame = mediaManageFrame();
    if (frame) {
      try {
        const state = frame.state();
        const sel = state && state.get ? state.get("selection") : null;
        if (sel && sel.each) {
          sel.each(function (model) {
            add(model.get("id"));
          });
        }
      } catch (e) {}
    }
    document
      .querySelectorAll(
        "#wp-media-grid .attachment.selected, #wp-media-grid .attachment[aria-checked='true']"
      )
      .forEach(function (el) {
        add(el.getAttribute("data-id"));
      });
    return ids;
  }

  function bustGridThumbs(ids) {
    const want = {};
    (ids || []).forEach(function (id) {
      want[Number(id)] = true;
    });
    const t = Date.now();
    document.querySelectorAll("#wp-media-grid .attachment").forEach(function (el) {
      const id = Number(el.getAttribute("data-id"));
      if (!want[id]) return;
      el.querySelectorAll("img").forEach(function (img) {
        const src = img.getAttribute("src") || "";
        if (!src) return;
        const clean = src.replace(/([?&])emis=\d+/g, "").replace(/[?&]$/, "");
        img.setAttribute("src", clean + (clean.indexOf("?") > -1 ? "&" : "?") + "emis=" + t);
      });
      if (window.wp && wp.media && wp.media.attachment) {
        const att = wp.media.attachment(id);
        if (att && att.fetch) att.fetch();
      }
    });
  }

  function showApplyResult(res, ids) {
    const host = $("emis-lib-apply-result");
    const updated = (res && res.updated) || [];
    const failed = (res && res.failed) || [];
    const names = updated
      .map(function (item) {
        return (item.filename || item.media_id) + " (#" + item.media_id + ")";
      })
      .join(", ");
    const msg =
      (res && res.message ? res.message + " " : "") +
      "Same media IDs, file rewritten in uploads as JPEG. " +
      (names ? names : "IDs " + ids.join(", "));
    status(msg, failed.length ? "err" : "ok");
    if (!host) return;
    host.innerHTML = "";
    const p = document.createElement("p");
    p.className = "description";
    p.textContent = msg;
    host.appendChild(p);
    if (failed.length) {
      const err = document.createElement("p");
      err.className = "description";
      err.textContent = failed
        .map(function (row) {
          return "#" + row.media_id + ": " + row.error;
        })
        .join(" · ");
      host.appendChild(err);
    }
  }

  function runLibraryApply() {
    const ids = selectedWpMediaIds();
    if (!ids.length) {
      status("Click Bulk select, tick files in the grid, then Apply.", "err");
      return;
    }
    const flags = pipeFrom("emis-lib");
    if (!flags.strip_meta && !flags.unify) {
      status("Turn on Strip or Unify first.", "err");
      return;
    }
    if (
      !window.confirm(
        "Are you sure? Apply pipeline to " +
          ids.length +
          " file(s)? Same media IDs stay. Files are rewritten as JPEG."
      )
    ) {
      return;
    }
    status("Applying pipeline to " + ids.length + " file(s)…", "wait");
    libBusy(true);
    request("library/apply", "POST", {
      ids: ids,
      strip_meta: flags.strip_meta,
      unify: flags.unify,
      rename_file: flags.rename_file,
    })
      .then(function (res) {
        libBusy(false);
        showApplyResult(res, ids);
        bustGridThumbs(ids);
      })
      .catch(function (err) {
        libBusy(false);
        status(err.message, "err");
      });
  }

  function styleLibraryBulkButtons() {
    const grid = $("wp-media-grid");
    if (!grid || grid._emisStyling) return;
    grid._emisStyling = true;
    const primary = grid.querySelector(".media-toolbar-primary");
    if (!primary) {
      grid._emisStyling = false;
      return;
    }
    const del = primary.querySelector(".delete-selected-button");
    if (del) {
      del.classList.add("emis-danger");
    }
    let apply = $("emis-lib-apply-native");
    if (!apply) {
      apply = document.createElement("button");
      apply.type = "button";
      apply.id = "emis-lib-apply-native";
      apply.className = "button media-button button-primary button-large hidden";
      apply.textContent = "Apply pipeline";
      apply.addEventListener("click", function (e) {
        e.preventDefault();
        e.stopPropagation();
        runLibraryApply();
      });
    }
    const selectOn = !!grid.querySelector(".media-toolbar-mode-select");
    apply.classList.toggle("hidden", !selectOn);
    if (del) {
      if (apply.previousElementSibling !== del || apply.parentNode !== primary) {
        del.insertAdjacentElement("afterend", apply);
      }
    } else if (apply.parentNode !== primary) {
      primary.appendChild(apply);
    }
    if (grid._emisDelAsk) return;
    grid._emisDelAsk = true;
    grid.addEventListener(
      "click",
      function (e) {
        const btn = e.target && e.target.closest ? e.target.closest(".delete-selected-button") : null;
        if (!btn) return;
        if (btn.getAttribute("data-emis-ok") === "1") {
          btn.removeAttribute("data-emis-ok");
          return;
        }
        e.preventDefault();
        e.stopImmediatePropagation();
        if (!window.confirm("Are you sure you want to delete the selected media files?")) {
          return;
        }
        libBusy(true);
        btn.setAttribute("data-emis-ok", "1");
        btn.click();
        window.clearTimeout(grid._emisDelSpinT);
        grid._emisDelSpinT = window.setTimeout(function () {
          libBusy(false);
        }, 8000);
      },
      true
    );
    if (window.jQuery && !grid._emisAjaxDel) {
      grid._emisAjaxDel = true;
      window.jQuery(document).on("ajaxComplete", function (e, xhr, s) {
        const blob = String((s && s.data) || "") + " " + String((s && s.url) || "");
        if (blob.indexOf("delete-post") !== -1 || /\/wp\/v2\/media\//.test(blob)) {
          window.clearTimeout(grid._emisDelSpinT);
          libBusy(false);
        }
      });
    }
    grid._emisStyling = false;
  }

  function pipeMultipart() {
    const flags = pipeFrom("emis-lib");
    return {
      emis_studio_pipe: flags.strip_meta || flags.unify ? "1" : "0",
      emis_strip_meta: flags.strip_meta ? "1" : "0",
      emis_unify: flags.unify ? "1" : "0",
      emis_rename_file: flags.rename_file ? "1" : "0",
    };
  }

  function assignPipeParams(target) {
    if (!target) return;
    const extra = pipeMultipart();
    target.emis_studio_pipe = extra.emis_studio_pipe;
    target.emis_strip_meta = extra.emis_strip_meta;
    target.emis_unify = extra.emis_unify;
    target.emis_rename_file = extra.emis_rename_file;
  }

  function syncUploaderParams() {
    if (!$("emis-lib-strip")) return;
    if (window.wp && wp.Uploader && wp.Uploader.defaults && wp.Uploader.defaults.multipart_params) {
      assignPipeParams(wp.Uploader.defaults.multipart_params);
    }
    try {
      const win = wp.media.frames.browse && wp.media.frames.browse.uploader;
      const inst = win && win.uploader;
      if (inst && inst.uploader && inst.uploader.settings && inst.uploader.settings.multipart_params) {
        assignPipeParams(inst.uploader.settings.multipart_params);
      }
      if (inst && inst.uploader && typeof inst.uploader.bind === "function" && !inst._emisBefore) {
        inst._emisBefore = true;
        inst.uploader.bind("BeforeUpload", function () {
          syncUploaderParams();
        });
      }
    } catch (e) {}
  }

  function pinMediaRouter() {
    if (!window.wp || !wp.media || !wp.media.view || !wp.media.view.MediaFrame || !wp.media.view.MediaFrame.Manage) {
      return;
    }
    const Router = wp.media.view.MediaFrame.Manage.Router;
    if (!Router || Router.prototype._emisPinned) return;
    Router.prototype._emisPinned = true;
    Router.prototype.baseUrl = function (url) {
      const page = "admin.php?page=emis-image-studio-library";
      url = url || "";
      if (url.indexOf("?") === 0) {
        return page + url.replace("?", "&");
      }
      if (url !== "") {
        return page + "&" + url.replace(/^\?/, "");
      }
      return page;
    };
  }

  function stayOnStudioLibrary() {
    pinMediaRouter();
    document.addEventListener(
      "click",
      function (e) {
        const a = e.target && e.target.closest ? e.target.closest("a") : null;
        if (!a) return;
        if (a.classList.contains("view-list") || a.classList.contains("view-grid") || a.closest(".view-switch")) {
          e.preventDefault();
          e.stopPropagation();
          return;
        }
        const href = a.getAttribute("href") || "";
        if (/upload\.php/i.test(href)) {
          e.preventDefault();
          e.stopPropagation();
        }
      },
      true
    );
  }

  function disableFixedToolbar() {
    try {
      if (wp.media.view.MediaFrame && wp.media.view.MediaFrame.Manage) {
        wp.media.view.MediaFrame.Manage.prototype.fixPosition = function () {};
      }
      const frame = wp.media.frames.browse || wp.media.frame;
      if (frame) {
        frame.fixPosition = function () {};
        if (frame.$window && frame.$window.off) {
          frame.$window.off("scroll resize");
        }
        if (frame.$ && frame.$(".attachments-browser").removeClass) {
          frame.$(".attachments-browser").removeClass("fixed");
        }
      }
    } catch (e) {}
  }

  function hookNativeUploads() {
    if (!window.EMIS || EMIS.page !== "library") return;
    disableFixedToolbar();
    stayOnStudioLibrary();
    syncUploaderParams();
    ["emis-lib-strip", "emis-lib-unify", "emis-lib-rename"].forEach(function (id) {
      on(id, "change", syncUploaderParams);
    });
    window.setTimeout(syncUploaderParams, 0);
    window.setTimeout(syncUploaderParams, 400);
    window.setTimeout(disableFixedToolbar, 0);
    window.setTimeout(disableFixedToolbar, 400);
    window.setTimeout(styleLibraryBulkButtons, 400);
    const grid = $("wp-media-grid");
    if (grid && !grid._emisApplyObs) {
      grid._emisApplyObs = true;
      const obs = new MutationObserver(function () {
        styleLibraryBulkButtons();
      });
      obs.observe(grid, { childList: true, subtree: true, attributes: true, attributeFilter: ["class"] });
    }
    if (!window.wp || !wp.Uploader || wp.Uploader.prototype._emisHook) return;
    wp.Uploader.prototype._emisHook = true;
    const prevInit = wp.Uploader.prototype.init;
    if (typeof prevInit === "function") {
      wp.Uploader.prototype.init = function () {
        prevInit.apply(this, arguments);
        syncUploaderParams();
      };
    }
    const prev = wp.Uploader.prototype.success;
    wp.Uploader.prototype.success = function () {
      if (typeof prev === "function") prev.apply(this, arguments);
      syncUploaderParams();
    };
  }

  function loadHistory() {
    busy("emis-history", true);
    const qs =
      "history?page=" +
      encodeURIComponent(String(histPage)) +
      "&per_page=8&kind=" +
      encodeURIComponent(histKind) +
      "&limit=200";
    return request(qs)
      .then(function (res) {
        renderHistory(res);
        busy("emis-history", false);
        status("");
      })
      .catch(function (err) {
        busy("emis-history", false);
        throw err;
      });
  }

  function renderHistory(payload) {
    const items = (payload && payload.items) || [];
    const pages = payload && payload.pages ? payload.pages : 1;
    histPage = payload && payload.page ? payload.page : 1;
    const filters = $("emis-hist-filters");
    if (filters && !filters.dataset.ready) {
      [
        ["all", "All"],
        ["pick", "Pick"],
        ["generate", "Generate"],
        ["save", "Save"],
        ["upload", "Upload"],
        ["apply", "Library"],
      ].forEach(function (pair) {
        const btn = document.createElement("button");
        btn.type = "button";
        btn.className = "button";
        btn.setAttribute("data-kind", pair[0]);
        btn.textContent = pair[1];
        btn.addEventListener("click", function () {
          histKind = pair[0];
          histPage = 1;
          filters.querySelectorAll(".button").forEach(function (el) {
            el.classList.toggle("button-primary", el.getAttribute("data-kind") === histKind);
          });
          status("Loading…", "wait");
          loadHistory().catch(function (err) {
            status(err.message, "err");
          });
        });
        filters.appendChild(btn);
      });
      filters.dataset.ready = "1";
    }
    if (filters) {
      filters.querySelectorAll(".button").forEach(function (el) {
        el.classList.toggle("button-primary", el.getAttribute("data-kind") === histKind);
      });
    }
    const pager = $("emis-hist-pager");
    if (pager) {
      pager.innerHTML = "";
      const prev = document.createElement("button");
      prev.type = "button";
      prev.className = "button";
      prev.textContent = "Prev";
      prev.disabled = histPage <= 1;
      prev.addEventListener("click", function () {
        if (histPage <= 1) return;
        histPage -= 1;
        status("Loading…", "wait");
        loadHistory().catch(function (err) {
          status(err.message, "err");
        });
      });
      const info = document.createElement("span");
      info.textContent = "Page " + histPage + " / " + pages + "  ·  " + (payload.count || 0) + " records";
      const next = document.createElement("button");
      next.type = "button";
      next.className = "button";
      next.textContent = "Next";
      next.disabled = histPage >= pages;
      next.addEventListener("click", function () {
        if (histPage >= pages) return;
        histPage += 1;
        status("Loading…", "wait");
        loadHistory().catch(function (err) {
          status(err.message, "err");
        });
      });
      pager.appendChild(prev);
      pager.appendChild(info);
      pager.appendChild(next);
    }
    const box = $("emis-history");
    if (!box) return;
    const allBox = $("emis-hist-all");
    if (allBox) allBox.checked = false;
    if (!items.length) {
      box.textContent = "No history yet.";
      syncHistDelete();
      return;
    }
    box.innerHTML = "";
    items.forEach(function (row) {
      const params = row.params || {};
      const res = row.result || {};
      const kind = row.kind || "";
      const card = document.createElement("article");
      card.className = "emis-hist-card emis-hist-card--" + kind;
      const pick = document.createElement("label");
      pick.className = "emis-hist-check";
      const cb = document.createElement("input");
      cb.type = "checkbox";
      cb.className = "emis-hist-id";
      cb.value = row.id || "";
      pick.appendChild(cb);
      card.appendChild(pick);
      if (res.large_url || res.url) {
        const img = document.createElement("img");
        img.className = "emis-hist-card__thumb";
        img.src = res.large_url || res.url;
        img.alt = "";
        card.appendChild(img);
      }
      const body = document.createElement("div");
      body.className = "emis-hist-card__body";
      const top = document.createElement("div");
      top.className = "emis-hist-card__top";
      const badge = document.createElement("span");
      badge.className = "emis-badge emis-badge--" + kind;
      badge.textContent = kindLabel(kind);
      const when = document.createElement("span");
      when.className = "emis-hist-card__date";
      when.textContent = formatWhen(row.created_at);
      top.appendChild(badge);
      top.appendChild(when);
      body.appendChild(top);
      const facts = document.createElement("div");
      facts.className = "emis-hist-card__facts";
      const bits = [
        fact("Service", row.service || params.service || params.provider),
        fact("Model", params.model),
        fact("Size", params.size),
        fact("media_id", res.media_id || res.attachment_id),
        kind === "pick" ? fact("Results", res.count) : null,
        kind === "apply" ? fact("Updated", res.updated || params.count) : null,
      ];
      bits.forEach(function (node) {
        if (node) facts.appendChild(node);
      });
      body.appendChild(facts);
      const lead = document.createElement("p");
      lead.className = "emis-hist-card__lead";
      lead.textContent = String(params.prompt || params.query || params.url || params.filename || params.title || "").slice(0, 220);
      body.appendChild(lead);
      const details = document.createElement("details");
      const sum = document.createElement("summary");
      sum.textContent = "API response";
      const pre = document.createElement("pre");
      pre.textContent = JSON.stringify(
        { kind: kind, service: row.service, params: params, result: res, api: row.api || null },
        null,
        2
      );
      details.appendChild(sum);
      details.appendChild(pre);
      body.appendChild(details);
      card.appendChild(body);
      box.appendChild(card);
    });
    if (!box.dataset.bound) {
      box.addEventListener("change", syncHistDelete);
      box.dataset.bound = "1";
    }
    syncHistDelete();
  }

  function loadLibrary() {
    busy("emis-lib-grid", true);
    const qs =
      "library?page=" +
      encodeURIComponent(String(libPage)) +
      "&per_page=18&search=" +
      encodeURIComponent(libSearch);
    return request(qs)
      .then(function (res) {
        renderLibrary(res);
        busy("emis-lib-grid", false);
      })
      .catch(function (err) {
        busy("emis-lib-grid", false);
        throw err;
      });
  }

  function renderLibrary(payload) {
    const items = (payload && payload.items) || [];
    const pages = payload && payload.pages ? payload.pages : 1;
    libPage = payload && payload.page ? payload.page : 1;
    const pager = $("emis-lib-pager");
    if (pager) {
      pager.innerHTML = "";
      const prev = document.createElement("button");
      prev.type = "button";
      prev.className = "button";
      prev.textContent = "Prev";
      prev.disabled = libPage <= 1;
      prev.addEventListener("click", function () {
        if (libPage <= 1) return;
        libPage -= 1;
        loadLibrary().catch(function (err) {
          status(err.message, "err");
        });
      });
      const info = document.createElement("span");
      info.textContent = "Page " + libPage + " / " + pages + "  ·  " + (payload.count || 0);
      const next = document.createElement("button");
      next.type = "button";
      next.className = "button";
      next.textContent = "Next";
      next.disabled = libPage >= pages;
      next.addEventListener("click", function () {
        if (libPage >= pages) return;
        libPage += 1;
        loadLibrary().catch(function (err) {
          status(err.message, "err");
        });
      });
      pager.appendChild(prev);
      pager.appendChild(info);
      pager.appendChild(next);
    }
    const allBox = $("emis-lib-all");
    if (allBox) allBox.checked = false;
    const grid = $("emis-lib-grid");
    grid.innerHTML = "";
    if (!items.length) {
      grid.textContent = "No images.";
      return;
    }
    items.forEach(function (item) {
      const fig = document.createElement("figure");
      fig.className = "emis-card";
      const lab = document.createElement("label");
      lab.className = "emis-card-check";
      const cb = document.createElement("input");
      cb.type = "checkbox";
      cb.className = "emis-lib-id";
      cb.value = String(item.media_id || item.attachment_id || "");
      lab.appendChild(cb);
      const img = document.createElement("img");
      img.src = item.thumb || item.large_url || item.url;
      img.alt = item.title || "";
      const cap = document.createElement("figcaption");
      cap.textContent = (item.title || item.filename || "") + " · " + (item.media_id || "");
      fig.appendChild(lab);
      fig.appendChild(img);
      fig.appendChild(cap);
      grid.appendChild(fig);
    });
  }

  function syncPipeline() {
    ["pick", "generate", "library"].forEach(function (ch) {
      const on = $("emis-set-" + ch + "-unify") && $("emis-set-" + ch + "-unify").checked;
      const box = $("emis-set-" + ch + "-pipeline");
      if (!box) return;
      box.classList.toggle("is-off", !on);
      box.querySelectorAll("input").forEach(function (inp) {
        inp.disabled = !on;
      });
    });
  }

  function readChannelPipeline(ch) {
    const p = "emis-set-" + ch + "-";
    return {
      strip_meta: $(p + "strip") ? $(p + "strip").checked : true,
      unify: $(p + "unify") ? $(p + "unify").checked : true,
      rename_file: $(p + "rename") ? $(p + "rename").checked : false,
      unify_crop: $(p + "unify-crop") ? $(p + "unify-crop").checked : true,
      unify_rotate: $(p + "unify-rotate") ? $(p + "unify-rotate").checked : true,
      unify_resize: $(p + "unify-resize") ? $(p + "unify-resize").checked : true,
      unify_color: $(p + "unify-color") ? $(p + "unify-color").checked : true,
      unify_grain: $(p + "unify-grain") ? $(p + "unify-grain").checked : true,
      unify_highlights: $(p + "unify-highlights") ? $(p + "unify-highlights").checked : true,
      crop_min: num(p + "crop-min", 2),
      crop_max: num(p + "crop-max", 4),
      rotate_min: num(p + "rotate-min", 0.3),
      rotate_max: num(p + "rotate-max", 0.8),
      resize_min: num(p + "resize-min", 1480),
      resize_max: num(p + "resize-max", 1680),
      jpeg_min: num(p + "jpeg-min", 86),
      jpeg_max: num(p + "jpeg-max", 91),
      grain_min: num(p + "grain-min", 1),
      grain_max: num(p + "grain-max", 2.5),
      color_amount: num(p + "color-amount", 6),
      highlights_amount: num(p + "highlights-amount", 5),
    };
  }

  function pairRow(label, idMin, idMax, step, min, max) {
    return (
      '<div class="emis-range">' +
      "<span>" +
      label +
      "</span>" +
      '<label>min <input type="number" id="' +
      idMin +
      '" step="' +
      step +
      '" min="' +
      min +
      '" max="' +
      max +
      '" /></label>' +
      '<label>max <input type="number" id="' +
      idMax +
      '" step="' +
      step +
      '" min="' +
      min +
      '" max="' +
      max +
      '" /></label>' +
      "</div>"
    );
  }

  function renderSettings() {
    const host = $("emis-settings-form");
    host.innerHTML = "";
    host.className = "emis-settings";
    const view = (catalog && catalog.settings) || settings || {};
    const creds = view.credentials || {};

    function group(title) {
      const div = document.createElement("div");
      div.className = "emis-group";
      const h = document.createElement("h2");
      h.textContent = title;
      div.appendChild(h);
      host.appendChild(div);
      return div;
    }

    const defaults = group("Defaults");
    defaults.insertAdjacentHTML(
      "beforeend",
      '<label>Default pick service</label><select id="emis-set-pick-service"></select>' +
        '<label>Default generate provider</label><select id="emis-set-gen-provider"></select>' +
        '<label><input type="checkbox" id="emis-set-save" /> Save generated images to media</label>' +
        '<label><input type="checkbox" id="emis-set-debug" /> Debug logging</label>'
    );
    fillSelect($("emis-set-pick-service"), catalog.pick || [], "slug", "label", view.pick_service);
    fillSelect($("emis-set-gen-provider"), catalog.generate || [], "slug", "label", view.generate_provider);
    $("emis-set-save").checked = !!view.save_to_media;
    $("emis-set-debug").checked = !!view.debug;

    function strengthFields(ch) {
      const p = "emis-set-" + ch + "-";
      return (
        '<div class="emis-pipeline" id="emis-set-' +
        ch +
        '-pipeline">' +
        '<p class="description">Unify strength for this page only.</p>' +
        '<label><input type="checkbox" id="' +
        p +
        'unify-crop" /> Random crop each edge</label>' +
        pairRow("Crop % per side", p + "crop-min", p + "crop-max", "0.1", "0.5", "20") +
        '<label><input type="checkbox" id="' +
        p +
        'unify-rotate" /> Micro-rotate then trim</label>' +
        pairRow("Rotate degrees", p + "rotate-min", p + "rotate-max", "0.1", "0", "15") +
        '<label><input type="checkbox" id="' +
        p +
        'unify-resize" /> Off-standard long side</label>' +
        pairRow("Long side px", p + "resize-min", p + "resize-max", "1", "400", "4096") +
        '<label><input type="checkbox" id="' +
        p +
        'unify-color" /> Color / contrast / saturation shift</label>' +
        '<div class="emis-range"><span>Color amount</span><label><input type="number" id="' +
        p +
        'color-amount" min="1" max="30" /></label></div>' +
        '<label><input type="checkbox" id="' +
        p +
        'unify-grain" /> Light luma grain</label>' +
        pairRow("Grain %", p + "grain-min", p + "grain-max", "0.1", "0.2", "8") +
        '<label><input type="checkbox" id="' +
        p +
        'unify-highlights" /> Soften highlights</label>' +
        '<div class="emis-range"><span>Highlights amount</span><label><input type="number" id="' +
        p +
        'highlights-amount" min="1" max="20" /></label></div>' +
        pairRow("JPEG quality", p + "jpeg-min", p + "jpeg-max", "1", "60", "95") +
        "</div>"
      );
    }

    function fillChannel(ch, title, explain) {
      const pipes = view.pipelines || {};
      const block = pipes[ch] || {};
      const box = group(title);
      box.insertAdjacentHTML(
        "beforeend",
        '<p class="description">' +
          explain +
          "</p>" +
          '<label><input type="checkbox" id="emis-set-' +
          ch +
          '-strip" /> Strip metadata</label>' +
          '<label><input type="checkbox" id="emis-set-' +
          ch +
          '-unify" /> Unify pixels</label>' +
          '<label><input type="checkbox" id="emis-set-' +
          ch +
          '-rename" /> Change filename (new path, busts CDN cache)</label>' +
          strengthFields(ch)
      );
      $("emis-set-" + ch + "-strip").checked = block.strip_meta !== false;
      $("emis-set-" + ch + "-unify").checked = block.unify !== false;
      $("emis-set-" + ch + "-rename").checked = !!block.rename_file;
      $("emis-set-" + ch + "-unify-crop").checked = block.unify_crop !== false;
      $("emis-set-" + ch + "-unify-rotate").checked = block.unify_rotate !== false;
      $("emis-set-" + ch + "-unify-resize").checked = block.unify_resize !== false;
      $("emis-set-" + ch + "-unify-color").checked = block.unify_color !== false;
      $("emis-set-" + ch + "-unify-grain").checked = block.unify_grain !== false;
      $("emis-set-" + ch + "-unify-highlights").checked = block.unify_highlights !== false;
      $("emis-set-" + ch + "-crop-min").value = block.crop_min != null ? block.crop_min : 2;
      $("emis-set-" + ch + "-crop-max").value = block.crop_max != null ? block.crop_max : 4;
      $("emis-set-" + ch + "-rotate-min").value = block.rotate_min != null ? block.rotate_min : 0.3;
      $("emis-set-" + ch + "-rotate-max").value = block.rotate_max != null ? block.rotate_max : 0.8;
      $("emis-set-" + ch + "-resize-min").value = block.resize_min != null ? block.resize_min : 1480;
      $("emis-set-" + ch + "-resize-max").value = block.resize_max != null ? block.resize_max : 1680;
      $("emis-set-" + ch + "-jpeg-min").value = block.jpeg_min != null ? block.jpeg_min : 86;
      $("emis-set-" + ch + "-jpeg-max").value = block.jpeg_max != null ? block.jpeg_max : 91;
      $("emis-set-" + ch + "-grain-min").value = block.grain_min != null ? block.grain_min : 1;
      $("emis-set-" + ch + "-grain-max").value = block.grain_max != null ? block.grain_max : 2.5;
      $("emis-set-" + ch + "-color-amount").value = block.color_amount != null ? block.color_amount : 6;
      $("emis-set-" + ch + "-highlights-amount").value =
        block.highlights_amount != null ? block.highlights_amount : 5;
      $("emis-set-" + ch + "-unify").addEventListener("change", syncPipeline);
    }

    fillChannel("pick", "Pick pipeline", "When you save a search result to media.");
    fillChannel("generate", "Generate pipeline", "When a generated image is saved to media.");
    fillChannel("library", "Library pipeline", "Uploads on this Library page and Bulk apply.");
    syncPipeline();

    const hist = group("History");
    hist.insertAdjacentHTML(
      "beforeend",
      '<label>Keep last N records (10–200)</label><input type="number" id="emis-set-history-limit" min="10" max="200" />' +
        '<p class="description">Does not delete media files. Selected rows are deleted on the History page.</p>'
    );
    $("emis-set-history-limit").value = view.history_limit != null ? view.history_limit : 50;

    const danger = $("emis-settings-danger");
    if (danger) {
      danger.innerHTML =
        "<h2>Danger</h2>" +
        '<p class="description">Wipes the Image Studio log only. Media files in the library stay. This cannot be undone.</p>' +
        '<button type="button" class="button emis-danger" id="emis-history-clear">Clear all history</button>';
      on("emis-history-clear", "click", function () {
        if (!window.confirm("Clear all Image Studio history? Media files stay.")) return;
        if (!window.confirm("Last check: delete every history row. Continue?")) return;
        status("Clearing history…", "wait");
        spinBtn($("emis-history-clear"), true);
        request("history/delete", "POST", { clear: true })
          .then(function (res) {
            spinBtn($("emis-history-clear"), false);
            status(res.message || "Cleared", "ok");
          })
          .catch(function (err) {
            spinBtn($("emis-history-clear"), false);
            status(err.message, "err");
          });
      });
    }

    (catalog.pick || []).concat(catalog.generate || []).forEach(function (svc) {
      if (!svc.credentials || !svc.credentials.length) return;
      const g = group(svc.label + " credentials");
      const stored = creds[svc.slug] || {};
      svc.credentials.forEach(function (field) {
        const lab = document.createElement("label");
        lab.textContent = field.label + (field.env ? " (" + field.env + ")" : "");
        const inp = document.createElement("input");
        inp.type = field.key.indexOf("key") >= 0 ? "password" : "text";
        inp.className = "regular-text";
        inp.setAttribute("data-cred-service", svc.slug);
        inp.setAttribute("data-cred-field", field.key);
        inp.placeholder = stored["has_" + field.key] ? "stored" : "";
        inp.value = field.key.indexOf("key") >= 0 ? "" : stored[field.key] || field.default || "";
        g.appendChild(lab);
        g.appendChild(inp);
      });
    });
  }

  function restoreLast(last) {
    last = last || {};
    const pick = last.pick;
    if (pick && $("emis-pick-query")) {
      const p = pick.params || {};
      const r = pick.result || {};
      if (p.service && $("emis-pick-service")) $("emis-pick-service").value = p.service;
      if (p.per_page && $("emis-pick-count")) $("emis-pick-count").value = p.per_page;
      if (p.orientation && $("emis-pick-orientation")) $("emis-pick-orientation").value = p.orientation;
      if (p.query) $("emis-pick-query").value = p.query;
      if (r.items && r.items.length) {
        renderPick(r.items);
      }
    }
    const gen = last.generate;
    if (gen && $("emis-gen-provider")) {
      const p = gen.params || {};
      const r = gen.result || {};
      const current = $("emis-gen-provider").value;
      if (!p.provider || p.provider === current) {
        if (p.size) genSize = p.size;
        onProviderChange();
        if (p.model) $("emis-gen-model").value = p.model;
        if (p.prompt) $("emis-gen-prompt").value = p.prompt;
        if (r.url) renderMediaPreview($("emis-gen-result"), r);
      } else {
        onProviderChange();
      }
    }
  }

  function applyCatalog(data) {
    catalog = data;
    settings = data.settings || {};
    if ($("emis-pick-service")) {
      fillSelect($("emis-pick-service"), data.pick || [], "slug", "label", settings.pick_service);
      $("emis-pick-count").value = settings.pick_per_page || 12;
      $("emis-pick-orientation").value = settings.pick_orientation || "landscape";
    }
    if ($("emis-gen-provider")) {
      fillSelect($("emis-gen-provider"), data.generate || [], "slug", "label", settings.generate_provider);
      $("emis-gen-save").checked = settings.save_to_media !== false;
      genSize = settings.generate_size || "";
      onProviderChange();
    }
    syncPipeFlags();
    if ($("emis-settings-form")) {
      renderSettings();
      busy("emis-settings-form", false);
    }
    restoreLast(data.last);
    busy("emis-gen-sizes", false);
    if ($("emis-history")) {
      loadHistory().catch(function (err) {
        status(err.message, "err");
      });
    }
    status("");
  }

  function bind() {
    hookNativeUploads();
    bindPipePrefs();

    on("emis-pick-service", "change", function () {
      savePrefs({ pick_service: $("emis-pick-service").value }).catch(function (err) {
        status(err.message, "err");
      });
    });
    on("emis-pick-count", "change", function () {
      savePrefs({ pick_per_page: Number($("emis-pick-count").value || 12) }).catch(function () {});
    });
    on("emis-pick-orientation", "change", function () {
      savePrefs({ pick_orientation: $("emis-pick-orientation").value }).catch(function () {});
    });
    on("emis-gen-provider", "change", function () {
      onProviderChange();
      savePrefs({ generate_provider: $("emis-gen-provider").value }).catch(function (err) {
        status(err.message, "err");
      });
    });
    on("emis-gen-model", "change", function () {
      savePrefs({ generate_model: $("emis-gen-model").value }).catch(function () {});
    });
    on("emis-gen-save", "change", function () {
      savePrefs({ save_to_media: $("emis-gen-save").checked }).catch(function () {});
    });

    on("emis-pick-go", "click", function () {
      status("Searching…", "wait");
      spinBtn($("emis-pick-go"), true);
      busy("emis-pick-grid", true);
      request("search", "POST", {
        service: $("emis-pick-service").value,
        query: $("emis-pick-query").value,
        per_page: Number($("emis-pick-count").value || 12),
        orientation: $("emis-pick-orientation").value,
      })
        .then(function (res) {
          renderPick(res.items);
          busy("emis-pick-grid", false);
          spinBtn($("emis-pick-go"), false);
          status(res.message || "OK", "ok");
        })
        .catch(function (err) {
          busy("emis-pick-grid", false);
          spinBtn($("emis-pick-go"), false);
          status(err.message, "err");
        });
    });

    on("emis-gen-go", "click", function () {
      status("Generating…", "wait");
      spinBtn($("emis-gen-go"), true);
      $("emis-gen-result").innerHTML = "";
      busy("emis-gen-result", true);
      const flags = pipeFrom("emis-gen");
      request("generate", "POST", {
        provider: $("emis-gen-provider").value,
        model: $("emis-gen-model").value,
        size: genSize,
        prompt: $("emis-gen-prompt").value,
        save_to_media: $("emis-gen-save").checked,
        strip_meta: flags.strip_meta,
        unify: flags.unify,
        rename_file: flags.rename_file,
      })
        .then(function (res) {
          busy("emis-gen-result", false);
          spinBtn($("emis-gen-go"), false);
          status(res.message || "OK", "ok");
          renderMediaPreview($("emis-gen-result"), res);
        })
        .catch(function (err) {
          busy("emis-gen-result", false);
          spinBtn($("emis-gen-go"), false);
          status(err.message, "err");
        });
    });

    on("emis-upload-go", "click", function () {
      const file = $("emis-upload-file").files && $("emis-upload-file").files[0];
      if (!file) {
        status("Choose an image file.", "err");
        return;
      }
      const flags = pipeFrom("emis-lib");
      const form = new FormData();
      form.append("file", file);
      form.append("filename", file.name);
      form.append("title", $("emis-upload-title").value || file.name);
      form.append("strip_meta", flags.strip_meta ? "1" : "0");
      form.append("unify", flags.unify ? "1" : "0");
      form.append("rename_file", flags.rename_file ? "1" : "0");
      status("Uploading…", "wait");
      busy("emis-lib-grid", true);
      requestFile("upload", form)
        .then(function (res) {
          status(res.message || "Uploaded", "ok");
          renderMediaPreview($("emis-upload-result"), res);
          return loadLibrary();
        })
        .catch(function (err) {
          status(err.message, "err");
        });
    });

    on("emis-lib-go", "click", function () {
      libSearch = $("emis-lib-search").value || "";
      libPage = 1;
      status("Loading library…", "wait");
      loadLibrary()
        .then(function () {
          status("OK", "ok");
        })
        .catch(function (err) {
          status(err.message, "err");
        });
    });

    on("emis-lib-all", "change", function () {
      const on = $("emis-lib-all").checked;
      document.querySelectorAll(".emis-lib-id").forEach(function (inp) {
        inp.checked = on;
      });
    });

    on("emis-lib-apply", "click", runLibraryApply);

    on("emis-hist-all", "change", function () {
      const on = $("emis-hist-all").checked;
      document.querySelectorAll(".emis-hist-id").forEach(function (inp) {
        inp.checked = on;
      });
      syncHistDelete();
    });

    on("emis-hist-delete", "click", function () {
      const ids = selectedIds(".emis-hist-id");
      if (!ids.length) {
        status("Select history rows.", "err");
        return;
      }
      if (!window.confirm("Delete selected history rows? Media files stay.")) return;
      status("Deleting…", "wait");
      spinBtn($("emis-hist-delete"), true);
      busy("emis-history", true);
      request("history/delete", "POST", { ids: ids })
        .then(function (res) {
          spinBtn($("emis-hist-delete"), false);
          status(res.message || "Deleted", "ok");
          return loadHistory();
        })
        .catch(function (err) {
          spinBtn($("emis-hist-delete"), false);
          busy("emis-history", false);
          status(err.message, "err");
        });
    });

    on("emis-settings-save", "click", function () {
      const credentials = {};
      document.querySelectorAll("[data-cred-service]").forEach(function (inp) {
        const svc = inp.getAttribute("data-cred-service");
        const field = inp.getAttribute("data-cred-field");
        if (!credentials[svc]) credentials[svc] = {};
        credentials[svc][field] = inp.value;
      });
      status("Saving settings…", "wait");
      spinBtn($("emis-settings-save"), true);
      busy("emis-settings-form", true);
      request("settings", "POST", {
        pick_service: $("emis-set-pick-service").value,
        generate_provider: $("emis-set-gen-provider").value,
        save_to_media: $("emis-set-save").checked,
        pick_strip_meta: $("emis-set-pick-strip").checked,
        pick_unify: $("emis-set-pick-unify").checked,
        generate_strip_meta: $("emis-set-generate-strip").checked,
        generate_unify: $("emis-set-generate-unify").checked,
        library_strip_meta: $("emis-set-library-strip").checked,
        library_unify: $("emis-set-library-unify").checked,
        pipelines: {
          pick: readChannelPipeline("pick"),
          generate: readChannelPipeline("generate"),
          library: readChannelPipeline("library"),
        },
        history_limit: num("emis-set-history-limit", 50),
        debug: $("emis-set-debug").checked,
        credentials: credentials,
      })
        .then(function (res) {
          settings = res.settings;
          status(res.message || "Saved", "ok");
          spinBtn($("emis-settings-save"), false);
          busy("emis-settings-form", false);
          return request("catalog");
        })
        .then(applyCatalog)
        .catch(function (err) {
          spinBtn($("emis-settings-save"), false);
          busy("emis-settings-form", false);
          status(err.message, "err");
        });
    });
  }

  if (!apiRoot) return;
  bind();
  status("Loading…", "wait");
  request("catalog")
    .then(applyCatalog)
    .catch(function (err) {
      busy("emis-gen-sizes", false);
      busy("emis-settings-form", false);
      busy("emis-lib-grid", false);
      busy("emis-history", false);
      status(err.message, "err");
    });
})();
