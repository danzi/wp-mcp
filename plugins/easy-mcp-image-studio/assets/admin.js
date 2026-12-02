(function () {
  const root = window.EMIS || {};
  const apiRoot = String(root.root || "");
  const nonce = String(root.nonce || "");
  const pluginUrl = String(root.pluginUrl || "");
  const COLLAPSE_KEY = "emis_set_collapse";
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
    const textNode = $(prefix + "-caption-text");
    const custom = textNode ? String(textNode.value || "").trim() : "";
    return {
      strip_meta: $(prefix + "-strip") ? $(prefix + "-strip").checked : true,
      unify: $(prefix + "-unify") ? $(prefix + "-unify").checked : true,
      rename_file: $(prefix + "-rename") ? $(prefix + "-rename").checked : false,
      caption: $(prefix + "-caption") ? $(prefix + "-caption").checked : false,
      caption_text: custom,
    };
  }

  function withCaptionText(payload, flags) {
    if (flags && flags.caption && flags.caption_text) {
      payload.caption_text = flags.caption_text;
    }
    return payload;
  }

  function syncPipeFlags() {
    const view = settings || {};
    const pipes = view.pipelines || {};
    const map = {
      pick: { ch: "pick", strip: "pick_strip_meta", unify: "pick_unify", rename: "pick_rename_file", caption: "pick_caption" },
      gen: { ch: "generate", strip: "generate_strip_meta", unify: "generate_unify", rename: "generate_rename_file", caption: "generate_caption" },
      lib: { ch: "library", strip: "library_strip_meta", unify: "library_unify", rename: "library_rename_file", caption: "library_caption" },
    };
    Object.keys(map).forEach(function (prefix) {
      const keys = map[prefix];
      const block = pipes[keys.ch] || {};
      const strip = $("emis-" + prefix + "-strip");
      const unify = $("emis-" + prefix + "-unify");
      const rename = $("emis-" + prefix + "-rename");
      const caption = $("emis-" + prefix + "-caption");
      const stripVal = block.strip_meta != null ? block.strip_meta : view[keys.strip];
      const unifyVal = block.unify != null ? block.unify : view[keys.unify];
      const renameVal = block.rename_file != null ? block.rename_file : view[keys.rename];
      const captionVal = block.caption != null ? block.caption : view[keys.caption];
      if (strip) strip.checked = stripVal != null ? !!stripVal : true;
      if (unify) unify.checked = unifyVal != null ? !!unifyVal : true;
      if (rename) rename.checked = !!renameVal;
      if (caption) caption.checked = !!captionVal;
      const text = $("emis-" + prefix + "-caption-text");
      if (text) {
        text.disabled = !caption || !caption.checked;
        const def = block.caption_text ? String(block.caption_text) : "";
        text.placeholder = def !== "" ? def : "Empty = use Settings default";
        previewCaptionChannel(keys.ch);
      }
    });
  }

  function bindPipePrefs() {
    const map = {
      pick: { strip: "pick_strip_meta", unify: "pick_unify", rename: "pick_rename_file", caption: "pick_caption" },
      gen: { strip: "generate_strip_meta", unify: "generate_unify", rename: "generate_rename_file", caption: "generate_caption" },
      lib: { strip: "library_strip_meta", unify: "library_unify", rename: "library_rename_file", caption: "library_caption" },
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
        payload[keys.caption] = $("emis-" + prefix + "-caption")
          ? $("emis-" + prefix + "-caption").checked
          : false;
        savePrefs(payload).catch(function () {});
      }
      on("emis-" + prefix + "-strip", "change", persist);
      on("emis-" + prefix + "-unify", "change", persist);
      on("emis-" + prefix + "-rename", "change", persist);
      on("emis-" + prefix + "-caption", "change", function () {
        const text = $("emis-" + prefix + "-caption-text");
        const box = $("emis-" + prefix + "-caption");
        if (text) text.disabled = !box || !box.checked;
        persist();
      });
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

  function sizeList(provider) {
    const model = currentGenModel(provider);
    if (model && model.sizes && model.sizes.length) return model.sizes;
    return (provider && provider.sizes) || [];
  }

  function parseSizeId(id) {
    const raw = String(id || "");
    const at = raw.indexOf("@");
    if (at > 0) {
      return { aspect: raw.slice(0, at), extra: raw.slice(at + 1) };
    }
    return { aspect: raw || "1:1", extra: "" };
  }

  function currentPixels() {
    return $("emis-gen-pixels") && $("emis-gen-pixels").value
      ? $("emis-gen-pixels").value
      : (settings && settings.generate_pixels) || "1";
  }

  function currentGrokK() {
    if ($("emis-gen-k") && $("emis-gen-k").value) return $("emis-gen-k").value;
    const extra = parseSizeId(genSize).extra;
    if (extra === "2k" || extra === "2") return "2k";
    return "1k";
  }

  function cardIsOn(card) {
    if (card.id === genSize) return true;
    return parseSizeId(genSize).aspect === (card.aspect || card.id);
  }

  function fillGrokK() {
    const sel = $("emis-gen-k");
    if (!sel) return;
    const extra = parseSizeId(genSize).extra;
    let cur = extra === "2k" || extra === "2" ? "2k" : "1k";
    fillSelect(sel, [
      { slug: "1k", label: "1k" },
      { slug: "2k", label: "2k" },
    ], "slug", "label", cur);
    if (!sel.value) sel.value = "1k";
  }

  function fillReplicatePixels(provider) {
    const sel = $("emis-gen-pixels");
    if (!sel) return;
    const model = currentGenModel(provider);
    const pixels = (model && model.pixels) || (provider && provider.pixels) || [];
    const items = pixels.map(function (p) {
      return { slug: String(p), label: String(p) + " MP" };
    });
    fillSelect(sel, items, "slug", "label", (settings && settings.generate_pixels) || "1");
    if (!sel.value && items[0]) sel.value = items[0].slug;
  }

  function renderSizes(provider) {
    const wrap = $("emis-gen-sizes");
    if (!wrap) return;
    wrap.innerHTML = "";
    const sizes = sizeList(provider);
    const valid = sizes.some(function (s) {
      return cardIsOn(s);
    });
    if (!valid) genSize = sizes[0] ? sizes[0].id : "";
    sizes.forEach(function (card) {
      const btn = document.createElement("button");
      btn.type = "button";
      btn.className = "emis-size" + (cardIsOn(card) ? " is-on" : "");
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
        const prefs = { generate_size: genSize };
        if (provider && provider.slug === "replicate") {
          prefs.generate_aspect = card.aspect || card.id;
          prefs.generate_pixels = currentPixels();
          prefs.generate_size = prefs.generate_aspect + "@" + prefs.generate_pixels;
          updateReplicateCost(currentGenModel(provider));
        }
        if (provider && provider.slug === "grok") {
          prefs.generate_aspect = card.aspect || card.id;
          prefs.generate_size = prefs.generate_aspect + "@" + currentGrokK();
        }
        savePrefs(prefs).catch(function () {});
      });
      wrap.appendChild(btn);
    });
    if (provider && provider.slug === "replicate") {
      updateReplicateCost(currentGenModel(provider));
    }
  }

  function currentGenModel(provider) {
    const slug = $("emis-gen-model") ? $("emis-gen-model").value : "";
    const models = (provider && provider.models) || [];
    for (let i = 0; i < models.length; i += 1) {
      if (models[i].slug === slug) return models[i];
    }
    return models[0] || null;
  }

  function updateReplicateCost(model) {
    const node = $("emis-gen-cost");
    if (!node) return;
    if (!model) {
      node.textContent = "";
      node.classList.add("is-hidden");
      return;
    }
    const pixels = Number(currentPixels() || 1);
    let usd = 0;
    if (model.price_mode === "per_mp") {
      usd = pixels * Number(model.price_usd_per_mp || 0);
    } else {
      usd = Number(model.price_usd_per_image || 0);
    }
    node.textContent = "Estimated cost: $" + usd.toFixed(5);
    node.classList.remove("is-hidden");
  }

  function onProviderChange() {
    if (!$("emis-gen-provider")) return;
    const slug = $("emis-gen-provider").value;
    const provider = providerOf(slug);
    fillSelect($("emis-gen-model"), (provider && provider.models) || [], "slug", "label", settings && settings.generate_model);
    const grokRes = $("emis-gen-res");
    const repGeo = $("emis-gen-replicate");
    if (grokRes) grokRes.classList.toggle("is-hidden", slug !== "grok");
    if (repGeo) repGeo.classList.toggle("is-hidden", slug !== "replicate");
    if (slug === "replicate") {
      if (settings && settings.generate_size) genSize = settings.generate_size;
      else if (settings && settings.generate_aspect) genSize = settings.generate_aspect;
      fillReplicatePixels(provider);
    } else if (slug === "grok") {
      if (settings && settings.generate_size) genSize = settings.generate_size;
      else if (settings && settings.generate_aspect) genSize = settings.generate_aspect;
      fillGrokK();
    } else {
      genSize = settings && settings.generate_size ? settings.generate_size : "";
    }
    renderSizes(provider);
  }

  function renderMediaPreview(host, res) {
    host.innerHTML = "";
    if (!res) return;
    const src = res.url || res.large_url || "";
    if (src) {
      const img = document.createElement("img");
      img.src = src;
      img.alt = res.title || res.prompt || "";
      img.addEventListener("error", function () {
        if (res.large_url && img.src !== res.large_url) img.src = res.large_url;
      });
      host.appendChild(img);
    }
    const meta = document.createElement("p");
    meta.className = "description";
    const id = res.media_id || res.attachment_id || "";
    meta.textContent = id ? "media_id " + id + " · " + (res.url || "") : res.url || "";
    host.appendChild(meta);
    if (res.prompt) {
      const prompt = document.createElement("p");
      prompt.className = "emis-used-prompt";
      prompt.textContent = res.prompt;
      host.appendChild(prompt);
    }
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
        request("save-to-media", "POST", withCaptionText({
          url: item.url,
          title: item.title || "",
          alt: item.title || "",
          source: item.source || "",
          strip_meta: flags.strip_meta,
          unify: flags.unify,
          rename_file: flags.rename_file,
          caption: flags.caption,
        }, flags))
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

  function bustGridThumbs(ids, updated) {
    const want = {};
    const fresh = {};
    (ids || []).forEach(function (id) {
      want[Number(id)] = true;
    });
    (updated || []).forEach(function (item) {
      if (item && item.media_id) fresh[Number(item.media_id)] = item;
    });
    const t = Date.now();
    document.querySelectorAll("#wp-media-grid .attachment").forEach(function (el) {
      const id = Number(el.getAttribute("data-id"));
      if (!want[id]) return;
      const item = fresh[id];
      const next = item && (item.thumb || item.large_url || item.url);
      el.querySelectorAll("img").forEach(function (img) {
        if (next) {
          img.setAttribute("src", next);
          if (img.dataset) img.dataset.src = next;
          return;
        }
        const src = img.getAttribute("src") || "";
        if (!src) return;
        const clean = src.replace(/([?&])emis=\d+/g, "").replace(/[?&]$/, "");
        img.setAttribute("src", clean + (clean.indexOf("?") > -1 ? "&" : "?") + "emis=" + t);
      });
      if (window.wp && wp.media && wp.media.attachment) {
        const att = wp.media.attachment(id);
        if (att && item) {
          att.set({
            url: item.url || att.get("url"),
            filename: item.filename || att.get("filename"),
            mime: item.mime || att.get("mime"),
          });
        }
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
    if (!flags.strip_meta && !flags.unify && !flags.caption) {
      status("Turn on Strip, Unify, or Caption first.", "err");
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
    request("library/apply", "POST", withCaptionText({
      ids: ids,
      strip_meta: flags.strip_meta,
      unify: flags.unify,
      rename_file: flags.rename_file,
      caption: flags.caption,
    }, flags))
      .then(function (res) {
        libBusy(false);
        showApplyResult(res, ids);
        bustGridThumbs(ids, res.updated || []);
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
      emis_studio_pipe: flags.strip_meta || flags.unify || flags.caption ? "1" : "0",
      emis_strip_meta: flags.strip_meta ? "1" : "0",
      emis_unify: flags.unify ? "1" : "0",
      emis_rename_file: flags.rename_file ? "1" : "0",
      emis_caption: flags.caption ? "1" : "0",
      emis_caption_text: flags.caption && flags.caption_text ? flags.caption_text : "",
    };
  }

  function assignPipeParams(target) {
    if (!target) return;
    const extra = pipeMultipart();
    target.emis_studio_pipe = extra.emis_studio_pipe;
    target.emis_strip_meta = extra.emis_strip_meta;
    target.emis_unify = extra.emis_unify;
    target.emis_rename_file = extra.emis_rename_file;
    target.emis_caption = extra.emis_caption;
    target.emis_caption_text = extra.emis_caption_text;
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
    ["emis-lib-strip", "emis-lib-unify", "emis-lib-rename", "emis-lib-caption"].forEach(function (id) {
      on(id, "change", syncUploaderParams);
    });
    on("emis-lib-caption-text", "input", syncUploaderParams);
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
      lead.textContent = String(params.prompt || params.query || params.url || params.filename || params.title || "");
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
      if (box) {
        box.classList.toggle("is-off", !on);
        box.querySelectorAll("input, select, textarea").forEach(function (inp) {
          inp.disabled = !on;
        });
        if (on) {
          box.querySelectorAll(".emis-pipe-sub").forEach(function (sub) {
            const parent = sub.getAttribute("data-parent") ? $(sub.getAttribute("data-parent")) : null;
            const subOn = !!(parent && parent.checked);
            sub.classList.toggle("is-off", !subOn);
            sub.querySelectorAll("input, select, textarea").forEach(function (inp) {
              inp.disabled = !subOn;
            });
          });
        }
      }
      const capOn = $("emis-set-" + ch + "-caption") && $("emis-set-" + ch + "-caption").checked;
      const capBox = $("emis-set-" + ch + "-caption-fields");
      if (capBox) {
        capBox.classList.toggle("is-off", !capOn);
        capBox.querySelectorAll("input, select, textarea").forEach(function (inp) {
          inp.disabled = !capOn;
        });
        const capSub = capBox.closest(".emis-pipe-sub");
        if (capSub) capSub.classList.toggle("is-off", !capOn);
        if (capOn) {
          capBox.querySelectorAll(".emis-pipe-sub").forEach(function (sub) {
            const parent = sub.getAttribute("data-parent") ? $(sub.getAttribute("data-parent")) : null;
            const subOn = !!(parent && parent.checked);
            sub.classList.toggle("is-off", !subOn);
            sub.querySelectorAll("input, select, textarea").forEach(function (inp) {
              inp.disabled = !subOn;
            });
          });
        }
      }
      const fontSel = $("emis-set-" + ch + "-caption-font");
      const customRow = $("emis-set-" + ch + "-caption-font-custom-row");
      if (customRow) customRow.style.display = fontSel && fontSel.value === "custom" ? "" : "none";
      previewCaptionChannel(ch);
    });
  }

  function readChannelPipeline(ch) {
    const p = "emis-set-" + ch + "-";
    return {
      strip_meta: $(p + "strip") ? $(p + "strip").checked : true,
      unify: $(p + "unify") ? $(p + "unify").checked : true,
      rename_file: $(p + "rename") ? $(p + "rename").checked : false,
      caption: $(p + "caption") ? $(p + "caption").checked : false,
      caption_text: $(p + "caption-text") ? $(p + "caption-text").value : "",
      caption_font: $(p + "caption-font") ? $(p + "caption-font").value : "sans",
      caption_font_custom: $(p + "caption-font-custom") ? $(p + "caption-font-custom").value : "",
      caption_bold: $(p + "caption-bold") ? $(p + "caption-bold").checked : false,
      caption_italic: $(p + "caption-italic") ? $(p + "caption-italic").checked : false,
      caption_size: num(p + "caption-size", 28),
      caption_color: $(p + "caption-color") ? $(p + "caption-color").value : "#ffffff",
      caption_stroke: num(p + "caption-stroke", 0),
      caption_stroke_color: $(p + "caption-stroke-color") ? $(p + "caption-stroke-color").value : "#000000",
      caption_bg: $(p + "caption-bg") ? $(p + "caption-bg").checked : false,
      caption_bg_color: $(p + "caption-bg-color") ? $(p + "caption-bg-color").value : "#000000",
      caption_bg_opacity: num(p + "caption-bg-opacity", 55),
      caption_bg_padding: num(p + "caption-bg-padding", 8),
      caption_bg_radius: num(p + "caption-bg-radius", 4),
      caption_mode: $(p + "caption-mode") ? $(p + "caption-mode").value : "relative",
      caption_left: num(p + "caption-left", 4),
      caption_top: num(p + "caption-top", 4),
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

    function collapseMap() {
      try {
        const raw = window.localStorage.getItem(COLLAPSE_KEY);
        const parsed = raw ? JSON.parse(raw) : {};
        return parsed && typeof parsed === "object" ? parsed : {};
      } catch (e) {
        return {};
      }
    }

    function group(title, id, startClosed) {
      const key = id || title;
      const stored = collapseMap();
      const closed = stored[key] != null ? !!stored[key] : !!startClosed;
      const div = document.createElement("div");
      div.className = "emis-group" + (closed ? " is-collapsed" : "");
      const btn = document.createElement("button");
      btn.type = "button";
      btn.className = "emis-group-toggle";
      btn.setAttribute("aria-expanded", closed ? "false" : "true");
      const caret = document.createElement("span");
      caret.className = "emis-group-caret";
      caret.setAttribute("aria-hidden", "true");
      const heading = document.createElement("span");
      heading.className = "emis-group-title";
      heading.textContent = title;
      btn.appendChild(caret);
      btn.appendChild(heading);
      const body = document.createElement("div");
      body.className = "emis-group-body";
      btn.addEventListener("click", function () {
        const nowClosed = !div.classList.contains("is-collapsed");
        div.classList.toggle("is-collapsed", nowClosed);
        btn.setAttribute("aria-expanded", nowClosed ? "false" : "true");
        const map = collapseMap();
        map[key] = nowClosed;
        try {
          window.localStorage.setItem(COLLAPSE_KEY, JSON.stringify(map));
        } catch (e) {}
      });
      div.appendChild(btn);
      div.appendChild(body);
      host.appendChild(div);
      return body;
    }

    const defaults = group("Defaults", "defaults", false);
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

    function pipeItem(id, label, inner) {
      return (
        '<div class="emis-pipe-item">' +
        '<label><input type="checkbox" id="' +
        id +
        '" /> ' +
        label +
        "</label>" +
        (inner
          ? '<div class="emis-pipe-sub" data-parent="' +
            id +
            '">' +
            inner +
            "</div>"
          : "") +
        "</div>"
      );
    }

    function strengthFields(ch) {
      const p = "emis-set-" + ch + "-";
      return (
        '<div class="emis-pipeline" id="emis-set-' +
        ch +
        '-pipeline">' +
        '<p class="description">Settings for this Unify checkbox only.</p>' +
        pipeItem(
          p + "unify-crop",
          "Random crop each edge",
          pairRow("Crop % per side", p + "crop-min", p + "crop-max", "0.1", "0.5", "20")
        ) +
        pipeItem(
          p + "unify-rotate",
          "Micro-rotate then trim",
          pairRow("Rotate degrees", p + "rotate-min", p + "rotate-max", "0.1", "0", "15")
        ) +
        pipeItem(
          p + "unify-resize",
          "Off-standard long side",
          pairRow("Long side px", p + "resize-min", p + "resize-max", "1", "400", "4096")
        ) +
        pipeItem(
          p + "unify-color",
          "Color / contrast / saturation shift",
          '<div class="emis-range"><span>Color amount</span><label><input type="number" id="' +
            p +
            'color-amount" min="1" max="30" /></label></div>'
        ) +
        pipeItem(
          p + "unify-grain",
          "Light luma grain",
          pairRow("Grain %", p + "grain-min", p + "grain-max", "0.1", "0.2", "8")
        ) +
        pipeItem(
          p + "unify-highlights",
          "Soften highlights",
          '<div class="emis-range"><span>Highlights amount</span><label><input type="number" id="' +
            p +
            'highlights-amount" min="1" max="20" /></label></div>'
        ) +
        '<div class="emis-pipe-item"><span class="emis-pipe-item__label">JPEG quality</span>' +
        pairRow("", p + "jpeg-min", p + "jpeg-max", "1", "60", "95") +
        "</div></div>"
      );
    }

    function captionFields(ch) {
      const p = "emis-set-" + ch + "-";
      return (
        pipeItem(
          p + "caption",
          "Caption text overlay",
          '<div class="emis-caption-fields" id="emis-set-' +
            ch +
            '-caption-fields">' +
            '<p class="description">Drawn after unify. Upload TTF/OTF in Caption fonts at the bottom. MCP caption_* replaces these defaults.</p>' +
            '<label class="emis-caption-text">Default text <textarea id="' +
            p +
            'caption-text" rows="6"></textarea></label>' +
            "<label>Font <select id=\"" +
            p +
            'caption-font"><option value="sans">sans</option><option value="serif">serif</option><option value="mono">mono</option><option value="custom">custom file</option></select></label>' +
            '<label id="' +
            p +
            'caption-font-custom-row">Custom file <select id="' +
            p +
            'caption-font-custom"></select></label>' +
            '<label><input type="checkbox" id="' +
            p +
            'caption-bold" /> Bold</label>' +
            '<label><input type="checkbox" id="' +
            p +
            'caption-italic" /> Italic / cursive</label>' +
            '<div class="emis-range"><span>Size px</span><label><input type="number" id="' +
            p +
            'caption-size" min="8" max="400" /></label></div>' +
            '<label>Fill <input type="color" id="' +
            p +
            'caption-color" /></label>' +
            '<div class="emis-range"><span>Stroke px (0 = off)</span><label><input type="number" id="' +
            p +
            'caption-stroke" min="0" max="20" /></label></div>' +
            '<label>Stroke <input type="color" id="' +
            p +
            'caption-stroke-color" /></label>' +
            pipeItem(
              p + "caption-bg",
              "Background overlay",
              '<label>Color <input type="color" id="' +
                p +
                'caption-bg-color" /></label>' +
                '<div class="emis-range"><span>Opacity %</span><label><input type="number" id="' +
                p +
                'caption-bg-opacity" min="0" max="100" /></label></div>' +
                '<div class="emis-range"><span>Padding px</span><label><input type="number" id="' +
                p +
                'caption-bg-padding" min="0" max="80" /></label></div>' +
                '<div class="emis-range"><span>Radius px</span><label><input type="number" id="' +
                p +
                'caption-bg-radius" min="0" max="80" /></label></div>'
            ) +
            "<label>Position <select id=\"" +
            p +
            'caption-mode"><option value="relative">relative % left/top</option><option value="fixed">fixed px left/top</option></select></label>' +
            '<div class="emis-range"><span>Left</span><label><input type="number" id="' +
            p +
            'caption-left" step="0.1" min="0" max="8000" /></label></div>' +
            '<div class="emis-range"><span>Top</span><label><input type="number" id="' +
            p +
            'caption-top" step="0.1" min="0" max="8000" /></label></div>' +
            "</div>"
        )
      );
    }

    function fillChannel(ch, title, explain) {
      const pipes = view.pipelines || {};
      const block = pipes[ch] || {};
      const box = group(title, ch, true);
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
          strengthFields(ch) +
          '<label><input type="checkbox" id="emis-set-' +
          ch +
          '-rename" /> Change filename (new path, busts CDN cache)</label>' +
          captionFields(ch)
      );
      $("emis-set-" + ch + "-strip").checked = block.strip_meta !== false;
      $("emis-set-" + ch + "-unify").checked = block.unify !== false;
      $("emis-set-" + ch + "-rename").checked = !!block.rename_file;
      $("emis-set-" + ch + "-caption").checked = !!block.caption;
      $("emis-set-" + ch + "-caption-text").value = block.caption_text != null ? block.caption_text : "";
      $("emis-set-" + ch + "-caption-font").value = block.caption_font || "sans";
      fillFontSelect($("emis-set-" + ch + "-caption-font-custom"), block.caption_font_custom || "");
      $("emis-set-" + ch + "-caption-bold").checked = !!block.caption_bold;
      $("emis-set-" + ch + "-caption-italic").checked = !!block.caption_italic;
      $("emis-set-" + ch + "-caption-size").value = block.caption_size != null ? block.caption_size : 28;
      $("emis-set-" + ch + "-caption-color").value = block.caption_color || "#ffffff";
      $("emis-set-" + ch + "-caption-stroke").value = block.caption_stroke != null ? block.caption_stroke : 0;
      $("emis-set-" + ch + "-caption-stroke-color").value = block.caption_stroke_color || "#000000";
      $("emis-set-" + ch + "-caption-bg").checked = !!block.caption_bg;
      $("emis-set-" + ch + "-caption-bg-color").value = block.caption_bg_color || "#000000";
      $("emis-set-" + ch + "-caption-bg-opacity").value =
        block.caption_bg_opacity != null ? block.caption_bg_opacity : 55;
      $("emis-set-" + ch + "-caption-bg-padding").value =
        block.caption_bg_padding != null ? block.caption_bg_padding : 8;
      $("emis-set-" + ch + "-caption-bg-radius").value =
        block.caption_bg_radius != null ? block.caption_bg_radius : 4;
      $("emis-set-" + ch + "-caption-mode").value = block.caption_mode === "fixed" ? "fixed" : "relative";
      $("emis-set-" + ch + "-caption-left").value = block.caption_left != null ? block.caption_left : 4;
      $("emis-set-" + ch + "-caption-top").value = block.caption_top != null ? block.caption_top : 4;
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
      $("emis-set-" + ch + "-caption").addEventListener("change", syncPipeline);
      $("emis-set-" + ch + "-caption-bg").addEventListener("change", syncPipeline);
      $("emis-set-" + ch + "-caption-font").addEventListener("change", syncPipeline);
      $("emis-set-" + ch + "-caption-font-custom").addEventListener("change", function () {
        previewCaptionChannel(ch);
      });
      $("emis-set-" + ch + "-caption-bold").addEventListener("change", function () {
        previewCaptionChannel(ch);
      });
      $("emis-set-" + ch + "-caption-italic").addEventListener("change", function () {
        previewCaptionChannel(ch);
      });
      [
        "unify-crop",
        "unify-rotate",
        "unify-resize",
        "unify-color",
        "unify-grain",
        "unify-highlights",
      ].forEach(function (id) {
        $("emis-set-" + ch + "-" + id).addEventListener("change", syncPipeline);
      });
    }

    fillChannel("pick", "Pick pipeline", "When you save a search result to media.");
    fillChannel("generate", "Generate pipeline", "When a generated image is saved to media.");
    fillChannel("library", "Library pipeline", "Uploads on this Library page and Bulk apply.");
    syncPipeline();

    const hist = group("History", "history", false);
    hist.insertAdjacentHTML(
      "beforeend",
      '<label>Keep last N records (10–200)</label><input type="number" id="emis-set-history-limit" min="10" max="200" />' +
        '<p class="description">Does not delete media files. Selected rows are deleted on the History page.</p>'
    );
    $("emis-set-history-limit").value = view.history_limit != null ? view.history_limit : 50;

    const dangerBody = group("Danger", "danger", true);
    if (dangerBody.parentNode) {
      dangerBody.parentNode.classList.add("emis-danger-zone");
    }
    dangerBody.insertAdjacentHTML(
      "beforeend",
      '<p class="description">Wipes the Image Studio log only. Media files in the library stay. This cannot be undone.</p>' +
        '<button type="button" class="button emis-danger" id="emis-history-clear">Clear all history</button>'
    );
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

    (catalog.pick || []).concat(catalog.generate || []).forEach(function (svc) {
      if (!svc.credentials || !svc.credentials.length) return;
      const g = group(svc.label + " credentials", "cred-" + svc.slug, true);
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
      if (svc.has_test) {
        const row = document.createElement("p");
        const btn = document.createElement("button");
        btn.type = "button";
        btn.className = "button";
        btn.id = "emis-test-" + svc.slug;
        btn.textContent = "Test connection";
        row.appendChild(btn);
        g.appendChild(row);
        on("emis-test-" + svc.slug, "click", function () {
          status("Testing " + svc.label + "…", "wait");
          spinBtn(btn, true);
          request("test-connection", "POST", { provider: svc.slug })
            .then(function (res) {
              spinBtn(btn, false);
              status(res.message || "Connection successful.", "ok");
            })
            .catch(function (err) {
              spinBtn(btn, false);
              status(err.message, "err");
            });
        });
      }
    });

    const fontsBody = group("Caption fonts", "fonts", false);
    fontsBody.insertAdjacentHTML(
      "beforeend",
      '<p class="description">TTF or OTF, latin filename, max 8 MB. Stored in uploads (not the plugin folder), so updates do not delete them. Then choose the file under Caption → custom file. WordPress user needs Administrator (manage_options).</p>' +
        '<div id="emis-font-status" class="emis-font-status"></div>' +
        '<div id="emis-font-list" class="emis-font-list"></div>' +
        '<div class="emis-font-upload">' +
        '<input type="file" id="emis-font-file" accept=".ttf,.otf,font/ttf,font/otf,application/font-sfnt" />' +
        '<button type="button" class="button" id="emis-font-upload">Upload font</button>' +
        "</div>"
    );
    renderFontDirStatus();
    renderFontRows();
    on("emis-font-upload", "click", function () {
      const inp = $("emis-font-file");
      const file = inp && inp.files && inp.files[0];
      if (!file) {
        status("Choose a .ttf or .otf file.", "err");
        return;
      }
      const form = new FormData();
      form.append("file", file, file.name);
      form.append("filename", file.name);
      status("Uploading font…", "wait");
      spinBtn($("emis-font-upload"), true);
      requestFile("fonts", form)
        .then(function (res) {
          spinBtn($("emis-font-upload"), false);
          if (inp) inp.value = "";
          applyFonts(res.fonts || [], res.fonts_dir);
          status(res.message || "Font uploaded", "ok");
        })
        .catch(function (err) {
          spinBtn($("emis-font-upload"), false);
          status(err.message, "err");
        });
    });
  }

  function stackForKind(kind) {
    if (kind === "serif") return 'Georgia, "Times New Roman", Times, serif';
    if (kind === "mono") return 'ui-monospace, SFMono-Regular, Menlo, Consolas, "Courier New", monospace';
    return 'system-ui, -apple-system, "Segoe UI", Arial, Helvetica, sans-serif';
  }

  function customFontFamily(filename) {
    const name = String(filename || "").replace(/^.*[\\/]/, "");
    if (!/^[a-zA-Z0-9._-]+\.(ttf|otf)$/i.test(name)) return "";
    const family = "EMIS-" + name.replace(/[^a-zA-Z0-9]+/g, "-");
    const id = "emis-ff-" + family;
    if (!document.getElementById(id) && pluginUrl) {
      const style = document.createElement("style");
      style.id = id;
      const fmt = /\.otf$/i.test(name) ? "opentype" : "truetype";
      const base = String((fontsDir().url || "")).replace(/\/?$/, "/");
      const url = base
        ? base + encodeURIComponent(name)
        : pluginUrl + "assets/fonts/" + encodeURIComponent(name);
      style.textContent =
        '@font-face{font-family:"' +
        family +
        '";src:url("' +
        url +
        '") format("' +
        fmt +
        '");font-weight:100 900;font-style:normal italic;}';
      document.head.appendChild(style);
    }
    return family;
  }

  function styleCaptionTextarea(node, font, custom, bold, italic) {
    if (!node) return;
    let family = stackForKind(font);
    if (font === "custom" && custom) {
      const loaded = customFontFamily(custom);
      if (loaded) family = '"' + loaded + '", ' + family;
    }
    node.style.fontFamily = family;
    node.style.fontWeight = bold ? "700" : "400";
    node.style.fontStyle = italic ? "italic" : "normal";
  }

  function previewCaptionChannel(ch) {
    const p = "emis-set-" + ch + "-";
    const setNode = $(p + "caption-text");
    const pageIds = { pick: "emis-pick-caption-text", generate: "emis-gen-caption-text", library: "emis-lib-caption-text" };
    const pageNode = $(pageIds[ch]);
    let font = "sans";
    let custom = "";
    let bold = false;
    let italic = false;
    if ($(p + "caption-font")) {
      font = $(p + "caption-font").value || "sans";
      custom = $(p + "caption-font-custom") ? $(p + "caption-font-custom").value : "";
      bold = !!( $(p + "caption-bold") && $(p + "caption-bold").checked );
      italic = !!( $(p + "caption-italic") && $(p + "caption-italic").checked );
    } else {
      const pipes = ((settings || (catalog && catalog.settings)) || {}).pipelines || {};
      const block = pipes[ch] || {};
      font = block.caption_font || "sans";
      custom = block.caption_font_custom || "";
      bold = !!block.caption_bold;
      italic = !!block.caption_italic;
    }
    styleCaptionTextarea(setNode, font, custom, bold, italic);
    styleCaptionTextarea(pageNode, font, custom, bold, italic);
  }

  function fontNames() {
    return (catalog && catalog.fonts) || [];
  }

  function fillFontSelect(node, current) {
    if (!node) return;
    const names = fontNames();
    const cur = String(current || node.value || "");
    node.innerHTML = "";
    const empty = document.createElement("option");
    empty.value = "";
    empty.textContent = names.length ? "Select a font…" : "Upload a font below";
    node.appendChild(empty);
    names.forEach(function (name) {
      const opt = document.createElement("option");
      opt.value = name;
      opt.textContent = name;
      node.appendChild(opt);
    });
    if (cur && names.indexOf(cur) < 0) {
      const missing = document.createElement("option");
      missing.value = cur;
      missing.textContent = cur + " (missing)";
      node.appendChild(missing);
    }
    node.value = cur;
  }

  function fontsDir() {
    return (catalog && catalog.fonts_dir) || {};
  }

  function fontsWritable() {
    return fontsDir().writable !== false;
  }

  function applyFonts(names, dir) {
    if (catalog) {
      catalog.fonts = names || [];
      if (dir) catalog.fonts_dir = dir;
    }
    ["pick", "generate", "library"].forEach(function (ch) {
      fillFontSelect($("emis-set-" + ch + "-caption-font-custom"));
      previewCaptionChannel(ch);
    });
    renderFontDirStatus();
    renderFontRows();
  }

  function renderFontDirStatus() {
    const box = $("emis-font-status");
    if (!box) return;
    const info = fontsDir();
    const writable = info.writable !== false;
    const user = info.php_user || "www-data";
    const mode = info.mode ? " current mode " + info.mode : "";
    const path = info.relative || info.path || "wp-content/uploads/easy-mcp-image-studio/fonts/";
    box.className = "emis-font-status " + (writable ? "is-ok" : "is-err");
    box.innerHTML =
      "<strong>" +
      (writable ? "Folder is writable" : "Folder is not writable") +
      "</strong>" +
      "<code>" +
      path +
      "</code>" +
      "PHP user: <code style=\"display:inline\">" +
      user +
      "</code>" +
      mode +
      ". Need: owner = that PHP user, directory <code style=\"display:inline\">chmod 775</code> (files 644). Example: <code>chown -R " +
      user +
      ":" +
      user +
      " " +
      path +
      " && chmod 775 " +
      path +
      "</code>";
    const up = $("emis-font-upload");
    const file = $("emis-font-file");
    if (up) up.disabled = !writable;
    if (file) file.disabled = !writable;
  }

  function renderFontRows() {
    const list = $("emis-font-list");
    if (!list) return;
    const names = fontNames();
    const canWrite = fontsWritable();
    list.innerHTML = "";
    if (!names.length) {
      list.insertAdjacentHTML("beforeend", '<p class="description">No custom fonts yet.</p>');
      return;
    }
    names.forEach(function (name) {
      const row = document.createElement("div");
      row.className = "emis-font-row";
      const lab = document.createElement("code");
      lab.textContent = name;
      const del = document.createElement("button");
      del.type = "button";
      del.className = "button button-small emis-danger";
      del.textContent = "Delete";
      del.disabled = !canWrite;
      del.addEventListener("click", function () {
        if (!window.confirm("Delete font " + name + "?")) return;
        status("Deleting font…", "wait");
        spinBtn(del, true);
        request("fonts/delete", "POST", { filename: name })
          .then(function (res) {
            applyFonts(res.fonts || [], res.fonts_dir);
            status(res.message || "Font deleted", "ok");
          })
          .catch(function (err) {
            spinBtn(del, false);
            status(err.message, "err");
          });
      });
      row.appendChild(lab);
      row.appendChild(del);
      list.appendChild(row);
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
      const provider = providerOf($("emis-gen-provider").value);
      if (provider && provider.slug === "replicate") {
        fillReplicatePixels(provider);
        renderSizes(provider);
      }
      if (provider && provider.slug === "grok") {
        fillGrokK();
        renderSizes(provider);
      }
      savePrefs({ generate_model: $("emis-gen-model").value }).catch(function () {});
    });
    on("emis-gen-k", "change", function () {
      savePrefs({
        generate_aspect: parseSizeId(genSize).aspect,
        generate_size: parseSizeId(genSize).aspect + "@" + currentGrokK(),
      }).catch(function () {});
    });
    on("emis-gen-pixels", "change", function () {
      const provider = providerOf($("emis-gen-provider") ? $("emis-gen-provider").value : "");
      if (provider && provider.slug === "replicate") {
        updateReplicateCost(currentGenModel(provider));
        savePrefs({
          generate_pixels: currentPixels(),
          generate_aspect: parseSizeId(genSize).aspect,
          generate_size: parseSizeId(genSize).aspect + "@" + currentPixels(),
        }).catch(function () {});
      }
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
      const provider = $("emis-gen-provider").value;
      const payload = {
        provider: provider,
        model: $("emis-gen-model").value,
        size: genSize,
        prompt: $("emis-gen-prompt").value,
        save_to_media: $("emis-gen-save").checked,
        strip_meta: flags.strip_meta,
        unify: flags.unify,
        rename_file: flags.rename_file,
        caption: flags.caption,
      };
      if (provider === "replicate") {
        payload.aspect_ratio = parseSizeId(genSize).aspect;
        payload.pixels = currentPixels();
        payload.size = payload.aspect_ratio + "@" + payload.pixels;
      }
      if (provider === "grok") {
        payload.size = parseSizeId(genSize).aspect + "@" + currentGrokK();
      }
      request("generate", "POST", withCaptionText(payload, flags))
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
      form.append("caption", flags.caption ? "1" : "0");
      if (flags.caption && flags.caption_text) {
        form.append("caption_text", flags.caption_text);
      }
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
