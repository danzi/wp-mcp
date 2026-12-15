/* Easy MCP Image Studio admin.js — version 1.1.173 */
(function () {
  const root = window.EMIS || {};
  const apiRoot = String(root.root || "");
  const nonce = String(root.nonce || "");
  const pluginUrl = String(root.pluginUrl || "");
  const COLLAPSE_KEY = "emis_set_collapse";
  const EMIS_JS_VERSION = "1.1.173";
  let catalog = null;
  let layoutPresets = [];
  let layoutPresetsFull = [];
  let layoutElements = [];
  let layoutPresetDirty = false;
  let layoutSelected = -1;
  let layoutCanvasShowAlt = false;
  let layoutDrag = null;
  let layoutSyncingJson = false;
  let layoutFormSyncing = false;
  let layoutHistory = [];
  let layoutHistoryIdx = -1;
  let layoutHistoryLock = false;
  let layoutHistoryKey = "";
  const LAYOUT_HISTORY_MAX = 60;
  const LAYOUT_HISTORY_STORE = "emis_layout_history_v1";
  const LAST_LAYOUT_KEY = "emis_last_layout_id";
  let layoutListInited = false;
  /** Snapshot of preset at last successful save / load from server (for Reset). */
  let layoutSavedSnapshot = null;
  /** In-memory clipboard for copy/paste of a single zone between presets. */
  let layoutElementClipboard = null;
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

  /**
   * When layout is on, role-bound captions should match MCP: content + sparse style
   * overrides only. Zone owns font/size/geometry — sending full card fonts made the
   * UI look identical on two cards while the server still applied different zone fonts
   * (or Auto resolved a different preset than the editor used).
   */
  function captionsForLayoutRequest(captions, layoutOn) {
    if (!layoutOn || !Array.isArray(captions)) return captions || [];
    // Role-bound + layout ON: keep admin card overrides that were allowed before
    // (color / stroke / bg / adaptive). Zone still owns font, size, geometry on the server.
    // IMPORTANT: do NOT send adaptive_color:false or bg:false — defaults on empty cards
    // would override the preset zone and kill darken/soft-plate (MCP omits those keys).
    const allow = {
      color: true,
      color_alt: true,
      adaptive_color: true,
      bg: true,
      bg_color: true,
      bg_color_alt: true,
      bg_opacity: true,
      stroke: true,
      stroke_color: true,
      stroke_opacity: true,
      stroke_alt: true,
      stroke_color_alt: true,
      stroke_opacity_alt: true,
    };
    return captions.map(function (row) {
      if (!row || typeof row !== "object") return row;
      const role = String(row.role || "").trim();
      if (!role) return row; // free item keeps full card style
      const out = { text: row.text || "", role: role };
      Object.keys(allow).forEach(function (k) {
        if (row[k] === undefined || row[k] === null) return;
        if (k === "adaptive_color" || k === "bg") {
          // Only forward explicit ON. Omitting false lets the zone win.
          if (!row[k]) return;
          out[k] = true;
          return;
        }
        if (row[k] === "" && (k.indexOf("alt") >= 0 || k === "color_alt")) {
          return;
        }
        out[k] = row[k];
      });
      return out;
    });
  }

  function pipeFrom(prefix) {
    const captionOn = $(prefix + "-caption") ? $(prefix + "-caption").checked : false;
    const imageOn = $(prefix + "-caption-image") ? $(prefix + "-caption-image").checked : false;
    const layoutOn = $(prefix + "-layout-enabled") ? $(prefix + "-layout-enabled").checked : false;
    // Role-lock disables font selects — re-enable so .value is reliable (same as readChannelPipeline).
    const tempEnabled = [];
    ["-text-list", "-image-list"].forEach(function (suf) {
      const list = $(prefix + suf);
      if (!list) return;
      list.querySelectorAll("input, select, textarea").forEach(function (inp) {
        if (inp.disabled) {
          inp.disabled = false;
          tempEnabled.push(inp);
        }
      });
    });
    let captions = captionOn
      ? readTextOverlays(prefix).filter(function (row) {
          return String(row.text || "").trim() !== "";
        })
      : [];
    let caption_images = imageOn
      ? readImageOverlays(prefix).filter(function (row) {
          return (row.url && String(row.url).trim()) || (row.media_id && Number(row.media_id) > 0);
        })
      : [];
    tempEnabled.forEach(function (inp) {
      inp.disabled = true;
    });
    captions = captionsForLayoutRequest(captions, layoutOn);
    // Auto (empty) must resolve to the same preset id the editor/Create used, otherwise
    // the server picks by aspect and can apply a different zone font set than the UI.
    let layoutPreset = $(prefix + "-layout-preset") ? String($(prefix + "-layout-preset").value || "").trim() : "";
    if (layoutOn && !layoutPreset && typeof resolveAutoPresetId === "function") {
      layoutPreset = resolveAutoPresetId() || "";
    }
    // apply_rot_overlay live-syncs image rotation inputs in the UI only.
    // Do NOT rewrite caption_images[].rotation here — that wiped manual per-image angles
    // (e.g. user set 60°, text had apply_rot + 0° → all images became 0 on generate).
    return {
      strip_meta: $(prefix + "-strip") ? $(prefix + "-strip").checked : true,
      unify: $(prefix + "-unify") ? $(prefix + "-unify").checked : true,
      rename_file: $(prefix + "-rename") ? $(prefix + "-rename").checked : false,
      create_new_file: $(prefix + "-create-new") ? $(prefix + "-create-new").checked : false,
      layout_enabled: layoutOn,
      layout_preset: layoutPreset,
      caption: captionOn,
      caption_image: imageOn,
      captions: captions,
      caption_images: caption_images,
    };
  }

  function withCaptionOverlays(payload, flags) {
    if (!flags) return payload;
    // Always send overlay lists so the page checkbox wins over Settings.
    // ON  → list (may be empty = no draw this run).
    // OFF → []  → explicit disable for this run (do not fall back to Settings).
    // With layout ON + role: sparse like MCP (zone owns font). Full cards only when
    // layout is off or the item has no role (free placement).
    const layoutOn = typeof flags.layout_enabled !== "undefined" ? !!flags.layout_enabled : !!payload.layout_enabled;
    let caps = flags.caption && Array.isArray(flags.captions) ? flags.captions : [];
    caps = captionsForLayoutRequest(caps, layoutOn);
    payload.captions = caps;
    payload.caption_items = caps;
    payload.caption = !!flags.caption && caps.length > 0;
    const imgs = flags.caption_image && Array.isArray(flags.caption_images) ? flags.caption_images : [];
    payload.caption_images = imgs;
    payload.caption_image_items = imgs;
    payload.caption_image = !!flags.caption_image && imgs.length > 0;
    if (typeof flags.layout_enabled !== "undefined") {
      payload.layout_enabled = !!flags.layout_enabled;
    }
    let preset = flags.layout_preset ? String(flags.layout_preset).trim() : "";
    if (layoutOn && !preset && typeof resolveAutoPresetId === "function") {
      preset = resolveAutoPresetId() || "";
    }
    if (preset) {
      payload.layout_preset = preset;
    }
    if (typeof flags.create_new_file !== "undefined") {
      payload.create_new_file = !!flags.create_new_file;
    }
    if (typeof flags.rename_file !== "undefined" && typeof payload.rename_file === "undefined") {
      payload.rename_file = !!flags.rename_file;
    }
    return payload;
  }

  /** @deprecated alias */
  function withCaptionText(payload, flags) {
    return withCaptionOverlays(payload, flags);
  }

  function pagePrefixToChannel(prefix) {
    if (prefix === "emis-pick") return "pick";
    if (prefix === "emis-gen") return "generate";
    if (prefix === "emis-lib") return "library";
    return "";
  }

  function channelToPagePrefix(ch) {
    if (ch === "pick") return "emis-pick";
    if (ch === "generate") return "emis-gen";
    if (ch === "library") return "emis-lib";
    return "";
  }

  function setPageOverlayEnabled(prefix) {
    const cap = $(prefix + "-caption");
    const capFields = $(prefix + "-caption-fields");
    if (capFields) capFields.classList.toggle("is-off", !cap || !cap.checked);
    const img = $(prefix + "-caption-image");
    const imgFields = $(prefix + "-image-fields");
    if (imgFields) imgFields.classList.toggle("is-off", !img || !img.checked);
  }

  function syncPipeFlags() {
    const view = settings || {};
    const pipes = view.pipelines || {};
    const map = {
      pick: { ch: "pick", strip: "pick_strip_meta", unify: "pick_unify", rename: "pick_rename_file", create: "pick_create_new_file", caption: "pick_caption" },
      gen: { ch: "generate", strip: "generate_strip_meta", unify: "generate_unify", rename: "generate_rename_file", create: "generate_create_new_file", caption: "generate_caption" },
      lib: { ch: "library", strip: "library_strip_meta", unify: "library_unify", rename: "library_rename_file", create: "library_create_new_file", caption: "library_caption" },
    };
    Object.keys(map).forEach(function (prefix) {
      const keys = map[prefix];
      const block = pipes[keys.ch] || {};
      const strip = $("emis-" + prefix + "-strip");
      const unify = $("emis-" + prefix + "-unify");
      const rename = $("emis-" + prefix + "-rename");
      const createNew = $("emis-" + prefix + "-create-new");
      const caption = $("emis-" + prefix + "-caption");
      const stripVal = block.strip_meta != null ? block.strip_meta : view[keys.strip];
      const unifyVal = block.unify != null ? block.unify : view[keys.unify];
      const renameVal = block.rename_file != null ? block.rename_file : view[keys.rename];
      const createVal = block.create_new_file != null ? block.create_new_file : (keys.create ? view[keys.create] : false);
      // Checkbox on if Settings has caption flag OR non-empty caption_items
      const items = block.caption_items || [];
      const captionVal =
        block.caption != null
          ? block.caption
          : view[keys.caption] != null
            ? view[keys.caption]
            : items.length > 0;
      if (strip) strip.checked = stripVal != null ? !!stripVal : true;
      if (unify) unify.checked = unifyVal != null ? !!unifyVal : true;
      if (rename) rename.checked = !!renameVal;
      if (createNew) createNew.checked = !!createVal;
      if (caption) caption.checked = !!captionVal;
      const pagePrefix = "emis-" + prefix;
      const imgBox = $(pagePrefix + "-caption-image");
      const imgItems = block.caption_image_items || [];
      var imgVal;
      if (block.caption_image === false) imgVal = false;
      else if (block.caption_image === true) imgVal = true;
      else imgVal = imgItems.length > 0;
      if (imgBox) imgBox.checked = !!imgVal;
      // Seed page lists from Settings pipeline (re-seed after Settings save).
      const forceSeed = !!view._emisForceSeed;
      const textList = $(pagePrefix + "-text-list");
      if (textList && (forceSeed || !textList._emisSeeded)) {
        textList._emisSeeded = true;
        renderTextOverlays(pagePrefix, textItemsFromBlock(block));
        bindPageOverlayLists(pagePrefix);
      }
      const imageList = $(pagePrefix + "-image-list");
      if (imageList && (forceSeed || !imageList._emisSeeded)) {
        imageList._emisSeeded = true;
        renderImageOverlays(pagePrefix, imageItemsFromBlock(block));
        bindPageOverlayLists(pagePrefix);
      }
      setPageOverlayEnabled(pagePrefix);
      previewCaptionChannel(keys.ch);
    });
    if (view._emisForceSeed) {
      delete view._emisForceSeed;
    }
  }

  function bindPipePrefs() {
    const map = {
      pick: { strip: "pick_strip_meta", unify: "pick_unify", rename: "pick_rename_file", create: "pick_create_new_file", caption: "pick_caption" },
      gen: { strip: "generate_strip_meta", unify: "generate_unify", rename: "generate_rename_file", create: "generate_create_new_file", caption: "generate_caption" },
      lib: { strip: "library_strip_meta", unify: "library_unify", rename: "library_rename_file", create: "library_create_new_file", caption: "library_caption" },
    };
    Object.keys(map).forEach(function (prefix) {
      const keys = map[prefix];
      function persistChannel() {
        // Page prefs: only flags. NEVER write caption_items / caption_image_items
        // from Pick/Generate/Library — those stay in Settings. Page lists go only
        // in the Save/Generate/Apply request via withCaptionOverlays().
        const pagePrefix = "emis-" + prefix;
        const flags = pipeFrom(pagePrefix);
        const payload = {};
        payload[keys.strip] = flags.strip_meta;
        payload[keys.unify] = flags.unify;
        payload[keys.rename] = flags.rename_file;
        if (keys.create) payload[keys.create] = !!flags.create_new_file;
        payload[keys.caption] = flags.caption;
        savePrefs(payload).catch(function () {});
      }
      on("emis-" + prefix + "-strip", "change", persistChannel);
      on("emis-" + prefix + "-unify", "change", persistChannel);
      on("emis-" + prefix + "-rename", "change", persistChannel);
      on("emis-" + prefix + "-create-new", "change", persistChannel);
      on("emis-" + prefix + "-caption", "change", function () {
        setPageOverlayEnabled("emis-" + prefix);
        persistChannel();
      });
      on("emis-" + prefix + "-caption-image", "change", function () {
        setPageOverlayEnabled("emis-" + prefix);
        persistChannel();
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

  /**
   * Real pixel label for a size card given current provider + tier (1k/2k or MP).
   * Prefer catalog maps; fall back to card.width/height or caption.
   */
  function cardPixelLabel(provider, card) {
    if (!card) return "";
    const aspect = String(card.aspect || card.id || "");
    if (provider && provider.slug === "openai") {
      if (card.width && card.height) return card.width + " × " + card.height;
      if (card.resolution) return String(card.resolution);
      return "";
    }
    if (provider && provider.slug === "grok") {
      const tier = currentGrokK();
      const key = aspect + "@" + tier;
      const map = (provider.accepts && provider.accepts.dimensions) || {};
      if (map[key] && map[key].label) return map[key].label;
      if (map[key] && map[key].width) return map[key].width + " × " + map[key].height;
      // Client-side fallback: long side 1024 / 2048
      const long = tier === "2k" ? 2048 : 1024;
      const parts = aspect.split(":");
      const rw = Math.max(1, Number(parts[0]) || 1);
      const rh = Math.max(1, Number(parts[1]) || 1);
      let w;
      let h;
      if (rw >= rh) {
        w = long;
        h = Math.round((long * rh) / rw);
      } else {
        h = long;
        w = Math.round((long * rw) / rh);
      }
      w -= w % 2;
      h -= h % 2;
      return w + " × " + h;
    }
    if (provider && provider.slug === "replicate") {
      const pix = currentPixels();
      const key = aspect + "@" + pix;
      const model = currentGenModel(provider);
      let map = null;
      if (model && model.dimensions) map = model.dimensions;
      else if (provider.accepts && provider.accepts.dimensions_by_model && model) {
        map = provider.accepts.dimensions_by_model[model.slug];
      }
      if (map && map[key]) {
        if (map[key].label) return map[key].label;
        if (map[key].width) return map[key].width + " × " + map[key].height;
      }
      if (card.width && card.height && String(card.pixels || "1") === String(pix)) {
        return card.width + " × " + card.height;
      }
      return card.resolution ? String(card.resolution) : "";
    }
    if (card.width && card.height) return card.width + " × " + card.height;
    return card.resolution ? String(card.resolution) : "";
  }

  function cardRatioText(card) {
    if (!card) return "";
    if (card.aspect) return String(card.aspect);
    if (card.ratio_w && card.ratio_h) return card.ratio_w + ":" + card.ratio_h;
    return "";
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
      lab.textContent = card.label || card.id;
      const ratio = document.createElement("span");
      ratio.className = "emis-size__ratio";
      ratio.textContent = cardRatioText(card);
      const px = document.createElement("span");
      px.className = "emis-size__px";
      px.textContent = cardPixelLabel(provider, card);
      btn.appendChild(box);
      btn.appendChild(lab);
      if (ratio.textContent) btn.appendChild(ratio);
      if (px.textContent) btn.appendChild(px);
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

  /** Refresh only the pixel line on size cards when 1k/2k or MP changes. */
  function refreshSizePixels(provider) {
    const wrap = $("emis-gen-sizes");
    if (!wrap || !provider) return;
    const sizes = sizeList(provider);
    const byId = {};
    sizes.forEach(function (c) {
      byId[c.id] = c;
    });
    wrap.querySelectorAll(".emis-size").forEach(function (btn) {
      const id = btn.getAttribute("data-size");
      const card = byId[id];
      let px = btn.querySelector(".emis-size__px");
      const label = cardPixelLabel(provider, card);
      if (!label) {
        if (px) px.remove();
        return;
      }
      if (!px) {
        px = document.createElement("span");
        px.className = "emis-size__px";
        btn.appendChild(px);
      }
      px.textContent = label;
    });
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
        request("save-to-media", "POST", withCaptionOverlays({
          url: item.url,
          title: item.title || "",
          alt: item.title || "",
          source: item.source || "",
          strip_meta: flags.strip_meta,
          unify: flags.unify,
          rename_file: flags.rename_file,
          create_new_file: !!flags.create_new_file,
        }, flags))
          .then(function (res) {
            spinBtn(btn, false);
            fig.classList.remove("is-busy");
            status((res.message || "Saved") + (res.media_id ? " media_id " + res.media_id : ""), "ok");
            // Refresh Library list without page reload
            if ($("emis-lib-grid")) {
              loadLibrary().catch(function () {});
            }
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

  /** Reload WP media grid after upload/apply/delete. Debounced + re-entry guard (no loops). */
  var _emisLibRefreshT = 0;
  var _emisLibRefreshing = false;
  function refreshWpMediaLibrary(ids) {
    const list = (ids || []).map(Number).filter(function (n) { return n > 0; });
    window.clearTimeout(_emisLibRefreshT);
    _emisLibRefreshT = window.setTimeout(function () {
      if (_emisLibRefreshing) return;
      _emisLibRefreshing = true;
      try {
        if (!window.wp || !wp.media) return;
        // Prefer updating known attachments over full library.more (avoids request storms).
        list.forEach(function (id) {
          if (!wp.media.attachment) return;
          const att = wp.media.attachment(id);
          if (att && typeof att.fetch === "function") {
            try { att.fetch(); } catch (e0) {}
          }
        });
        if (list.length) {
          bustGridThumbs(list, []);
        } else {
          // Full grid reset only when ids unknown (e.g. after delete).
          const frame = (wp.media.frames && wp.media.frames.browse) || wp.media.frame;
          let library = null;
          if (frame) {
            try {
              const content = frame.content && frame.content.get ? frame.content.get() : null;
              if (content && content.collection) library = content.collection;
            } catch (e1) {}
            if (!library && frame.state && frame.state.get) {
              library = frame.state.get("library");
            }
          }
          if (library && library.props && typeof library.props.set === "function") {
            library.props.set({ ignore: Date.now() });
            if (typeof library.more === "function") {
              library.more({ remove: true });
            }
          }
        }
      } catch (e) {
      } finally {
        window.setTimeout(function () {
          _emisLibRefreshing = false;
          try { styleLibraryBulkButtons(); } catch (e2) {}
        }, 600);
      }
    }, 350);
  }


  /** Put newly created attachments at the top of the WP media grid. */
  function injectMediaIntoLibrary(ids) {
    if (!window.wp || !wp.media || !ids || !ids.length) return;
    try {
      const frame = (wp.media.frames && wp.media.frames.browse) || wp.media.frame;
      let library = null;
      if (frame) {
        try {
          const content = frame.content && frame.content.get ? frame.content.get() : null;
          if (content && content.collection) library = content.collection;
        } catch (e0) {}
        if (!library && frame.state && frame.state.get) library = frame.state.get("library");
      }
      ids.forEach(function (raw) {
        const id = Number(raw);
        if (!id || !wp.media.attachment) return;
        const att = wp.media.attachment(id);
        const add = function () {
          if (!library) return;
          if (typeof library.add === "function") {
            library.add(att);
          }
          if (typeof library.unshift === "function") {
            try { library.unshift(att); } catch (e1) {}
          }
        };
        if (typeof att.fetch === "function") {
          att.fetch().done(add).fail(add);
        } else {
          add();
        }
      });
    } catch (e) {}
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
    const nText = flags.caption && flags.captions ? flags.captions.length : 0;
    const nImg = flags.caption_image && flags.caption_images ? flags.caption_images.length : 0;
    const hasCap = nText > 0 || nImg > 0;
    if (!flags.strip_meta && !flags.unify && !hasCap) {
      status("Turn on Strip, Unify, or Text/Image overlays (with non-empty text) first.", "err");
      return;
    }
    if (flags.caption && nText === 0) {
      status("Text overlays is ON but the list has no non-empty text. Add text or turn the checkbox off.", "err");
      return;
    }
    const bits = [];
    if (flags.strip_meta) bits.push("strip");
    if (flags.unify) bits.push("unify");
    if (flags.rename_file) bits.push("rename");
    if (flags.create_new_file) bits.push("new file");
    if (nText) bits.push(nText + " text overlay(s)");
    if (nImg) bits.push(nImg + " image overlay(s)");
    if (
      !window.confirm(
        "Apply to " +
          ids.length +
          " file(s)?\n" +
          bits.join(", ") +
          "\nSame media IDs. Rewritten as JPEG."
      )
    ) {
      return;
    }
    status("Applying pipeline to " + ids.length + " file(s)…", "wait");
    libBusy(true);
    request("library/apply", "POST", withCaptionOverlays({
      ids: ids,
      strip_meta: flags.strip_meta,
      unify: flags.unify,
      rename_file: flags.rename_file,
      create_new_file: !!flags.create_new_file,
    }, flags))
      .then(function (res) {
        libBusy(false);
        showApplyResult(res, ids);
        const rows = res.updated || [];
        const updatedIds = rows.map(function (u) {
          return u && (u.media_id || u.attachment_id || u.id);
        }).filter(Boolean);
        const newIds = rows.filter(function (u) {
          return u && (u.created_new || (u.source_media_id && Number(u.media_id) !== Number(u.source_media_id)));
        }).map(function (u) {
          return Number(u.media_id || u.attachment_id);
        }).filter(Boolean);
        // Rewritten originals: bust thumbs only. New files: inject into grid + soft refresh.
        bustGridThumbs(ids.concat(updatedIds), rows);
        if (newIds.length) {
          injectMediaIntoLibrary(newIds);
          refreshWpMediaLibrary(newIds);
        } else {
          refreshWpMediaLibrary(updatedIds.length ? updatedIds : ids);
        }
        if ($("emis-lib-grid")) {
          loadLibrary().catch(function () {});
        }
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
    try {
      const primary = grid.querySelector(".media-toolbar-primary");
      const secondary = grid.querySelector(".media-toolbar-secondary");
      // Delete can live in primary or secondary depending on WP version.
      const del =
        grid.querySelector(".media-toolbar .delete-selected-button") ||
        (primary && primary.querySelector(".delete-selected-button")) ||
        (secondary && secondary.querySelector(".delete-selected-button"));
      if (del) {
        del.classList.add("emis-danger");
      }
      let apply = $("emis-lib-apply-native");
      if (!apply) {
        apply = document.createElement("button");
        apply.type = "button";
        apply.id = "emis-lib-apply-native";
        // Next to Delete: normal media button (not extra-loud primary blue).
        apply.className = "button media-button button-large hidden emis-lib-apply-native";
        apply.textContent = "Apply pipeline";
        apply.addEventListener("click", function (e) {
          e.preventDefault();
          e.stopPropagation();
          runLibraryApply();
        });
      }
      const selectOn =
        !!grid.querySelector(".mode-select") ||
        !!grid.querySelector(".media-frame.mode-select") ||
        !!(del && !del.classList.contains("hidden") && del.offsetParent !== null) ||
        !!grid.querySelector(".attachment.selected, .attachment[aria-checked='true']");
      apply.classList.toggle("hidden", !selectOn);
      if (del && del.parentNode) {
        // Always sit immediately after Delete permanently.
        if (apply.parentNode !== del.parentNode || apply.previousElementSibling !== del) {
          del.insertAdjacentElement("afterend", apply);
        }
      } else if (primary) {
        if (apply.parentNode !== primary) primary.appendChild(apply);
      }
      // Soft busy on delete — do NOT double-confirm (WP already asks).
      if (!grid._emisDelBusy) {
        grid._emisDelBusy = true;
        grid.addEventListener(
          "click",
          function (e) {
            const btn = e.target && e.target.closest ? e.target.closest(".delete-selected-button") : null;
            if (!btn) return;
            libBusy(true);
            window.clearTimeout(grid._emisDelSpinT);
            grid._emisDelSpinT = window.setTimeout(function () {
              libBusy(false);
            }, 10000);
          },
          true
        );
      }
      if (window.jQuery && !grid._emisAjaxDel) {
        grid._emisAjaxDel = true;
        window.jQuery(document).on("ajaxComplete", function (e, xhr, s) {
          const blob = String((s && s.data) || "") + " " + String((s && s.url) || "");
          // ONLY permanent delete — do NOT match ordinary /wp/v2/media/ list fetches
          // (that caused infinite refresh ↔ ajaxComplete loop and froze the page).
          const isDelete =
            blob.indexOf("delete-post") !== -1 ||
            (blob.indexOf("/wp/v2/media/") !== -1 &&
              (blob.indexOf("force=true") !== -1 ||
                String((s && s.type) || "").toUpperCase() === "DELETE"));
          if (!isDelete) return;
          window.clearTimeout(grid._emisDelSpinT);
          libBusy(false);
          // WP already removed the attachment from the grid — do not force a second full reload.
        });
      }
    } finally {
      grid._emisStyling = false;
    }
  }

  function pipeMultipart() {
    const flags = pipeFrom("emis-lib");
    // Always run pipeline on library upload; server no-ops when nothing is active.
    // Always send overlay lists so page checkbox wins (OFF → [] disables Settings text).
    const out = {
      emis_studio_pipe: "1",
      emis_strip_meta: flags.strip_meta ? "1" : "0",
      emis_unify: flags.unify ? "1" : "0",
      emis_rename_file: flags.rename_file ? "1" : "0",
      emis_create_new_file: flags.create_new_file ? "1" : "0",
      captions: JSON.stringify(flags.caption && Array.isArray(flags.captions) ? flags.captions : []),
      caption_images: JSON.stringify(
        flags.caption_image && Array.isArray(flags.caption_images) ? flags.caption_images : []
      ),
    };
    return out;
  }

  function assignPipeParams(target) {
    if (!target) return;
    const extra = pipeMultipart();
    Object.keys(extra).forEach(function (k) {
      target[k] = extra[k];
    });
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
    ["emis-lib-strip", "emis-lib-unify", "emis-lib-rename", "emis-lib-create-new", "emis-lib-caption", "emis-lib-caption-image"].forEach(function (id) {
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
      let obsT = 0;
      const obs = new MutationObserver(function () {
        if (grid._emisStyling) return;
        window.clearTimeout(obsT);
        obsT = window.setTimeout(function () {
          styleLibraryBulkButtons();
        }, 120);
      });
      // childList only — watching class attributes + toggle("hidden") can feedback-loop.
      obs.observe(grid, { childList: true, subtree: true });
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
    wp.Uploader.prototype.success = function (response) {
      if (typeof prev === "function") prev.apply(this, arguments);
      syncUploaderParams();
      const id = response && (response.id || (response.data && response.data.id));
      const ids = id ? [id] : [];
      // One delayed refresh after pipeline may rewrite the uploaded file.
      if (ids.length) {
        window.setTimeout(function () {
          refreshWpMediaLibrary(ids);
        }, 800);
      }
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
        capBox.querySelectorAll("input, select, textarea, button").forEach(function (inp) {
          // Never disable card remove/collapse — otherwise × does nothing.
          if (inp.classList && (inp.classList.contains("emis-card-remove") || inp.classList.contains("emis-card-collapse"))) {
            inp.disabled = false;
            return;
          }
          if (inp.hasAttribute && (inp.hasAttribute("data-del-image") || inp.hasAttribute("data-del-text") || inp.hasAttribute("data-collapse-card"))) {
            inp.disabled = false;
            return;
          }
          inp.disabled = !capOn;
        });
        const capSub = capBox.closest(".emis-pipe-sub");
        if (capSub) capSub.classList.toggle("is-off", !capOn);
        if (capOn) {
          syncFontCustomVisibility(capBox);
        }
      }
      const imgOn = $("emis-set-" + ch + "-caption-image") && $("emis-set-" + ch + "-caption-image").checked;
      const imgBox = $("emis-set-" + ch + "-image-fields");
      if (imgBox) {
        imgBox.classList.toggle("is-off", !imgOn);
        imgBox.querySelectorAll("input, select, textarea, button").forEach(function (inp) {
          // Never disable card remove/collapse — otherwise × does nothing.
          if (inp.classList && (inp.classList.contains("emis-card-remove") || inp.classList.contains("emis-card-collapse"))) {
            inp.disabled = false;
            return;
          }
          if (inp.hasAttribute && (inp.hasAttribute("data-del-image") || inp.hasAttribute("data-del-text") || inp.hasAttribute("data-collapse-card"))) {
            inp.disabled = false;
            return;
          }
          inp.disabled = !imgOn;
        });
        const imgSub = imgBox.closest(".emis-pipe-sub");
        if (imgSub) imgSub.classList.toggle("is-off", !imgOn);
        if (imgOn) {
          imgBox.querySelectorAll(".emis-overlay-card").forEach(function (card) {
            const size = card.querySelector("[data-k=size]");
            const dims = card.querySelector(".emis-overlay-dims");
            if (dims) dims.style.display = size && size.value === "custom" ? "" : "none";
            const shape = card.querySelector("[data-k=shape]");
            const rad = card.querySelector(".emis-overlay-radius");
            if (rad) rad.style.display = shape && shape.value === "circle" ? "none" : "";
          });
        }
      }
      previewCaptionChannel(ch);
    });
  }

  function readChannelPipeline(ch) {
    const p = "emis-set-" + ch + "-";
    // Temporarily re-enable overlay fields so .value is reliable even if syncPipeline disabled them.
    ["text-list", "image-list"].forEach(function (suf) {
      var list = $("emis-set-" + ch + "-" + suf);
      if (!list) return;
      list.querySelectorAll("input, select, textarea").forEach(function (inp) {
        if (inp.disabled) {
          inp.disabled = false;
          inp.setAttribute("data-emis-was-disabled", "1");
        }
      });
    });
    var textItems = readTextOverlays("emis-set-" + ch).filter(function (row) {
      var text = String(row.text || "").trim();
      var role = String(row.role || "").trim();
      return text !== "" || role !== "";
    });
    var imageItems = readImageOverlays("emis-set-" + ch).filter(function (row) {
      var url = row.url && String(row.url).trim();
      var mid = row.media_id && Number(row.media_id) > 0;
      var role = row.role && String(row.role).trim();
      return !!(url || mid || role);
    });
    // restore disabled state
    ["text-list", "image-list"].forEach(function (suf) {
      var list = $("emis-set-" + ch + "-" + suf);
      if (!list) return;
      list.querySelectorAll("[data-emis-was-disabled]").forEach(function (inp) {
        inp.disabled = true;
        inp.removeAttribute("data-emis-was-disabled");
      });
    });
    var capOn = $(p + "caption") ? $(p + "caption").checked : false;
    var imgOn = $(p + "caption-image") ? $(p + "caption-image").checked : false;
    return {
      strip_meta: $(p + "strip") ? $(p + "strip").checked : true,
      unify: $(p + "unify") ? $(p + "unify").checked : true,
      rename_file: $(p + "rename") ? $(p + "rename").checked : false,
      create_new_file: $(p + "create-new") ? $(p + "create-new").checked : false,
      layout_enabled: $(p + "layout-enabled") ? $(p + "layout-enabled").checked : false,
      layout_preset: $(p + "layout-preset") ? $(p + "layout-preset").value : "",
      layout_resolve: $(p + "layout-resolve") ? $(p + "layout-resolve").value : "aspect_default",
      // Checkbox = active for pipeline; lists always saved so uncheck does not destroy cards.
      caption: !!capOn,
      caption_items: textItems,
      caption_image: !!imgOn,
      caption_image_items: imageItems,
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

  function textOverlayDefaults() {
    return {
      text: "",
      role: "",
      font: "sans",
      font_custom: "",
      bold: false,
      italic: false,
      underline: false,
      size: 28,
      color: "#ffffff",
      color_alt: "",
      adaptive_color: false,
      stroke: 0,
      stroke_color: "#000000",
      stroke_opacity: 100,
      stroke_alt: "",
      stroke_color_alt: "",
      stroke_opacity_alt: "",
      bg: false,
      bg_color: "#000000",
      bg_color_alt: "",
      bg_opacity: 55,
      bg_padding: 8,
      bg_radius: 4,
      bg_rotation: 0,
      opacity: 100,
      h_align: "left",
      v_align: "top",
      letter_spacing: 0,
      line_height: 1.25,
      size_to_content: false,
      text_overflow: "wrap",
      box_w: null,
      box_h: null,
      max_chars: 0,
      max_lines: 0,
      text_direction: "horizontal",
      shadow: 0,
      shadow_angle: 135,
      shadow_blur: 0,
      shadow_offset: 4,
      rotation: 0,
      apply_rot_overlay: false,
      mode: "relative",
      left: 4,
      top: 4,
      float_pos: false,
      float_x_min: -8,
      float_x_max: 8,
      float_y_min: -8,
      float_y_max: 8,
    };
  }

  function imageOverlayDefaults() {
    return {
      url: "",
      media_id: 0,
      role: "",
      size: "original",
      width: 0,
      height: 120,
      rel_width: 0,
      rel_height: 0,
      shape: "rect",
      radius: 0,
      scale: 1,
      fit_x: 50,
      fit_y: 50,
      opacity: 100,
      rotation: 0,
      shadow: 0,
      shadow_angle: 135,
      shadow_blur: 8,
      shadow_offset: 6,
      h_align: "center",
      v_align: "middle",
      mode: "relative",
      left: 4,
      top: 4,
      float_pos: false,
      float_x_min: -8,
      float_x_max: 8,
      float_y_min: -8,
      float_y_max: 8,
    };
  }

  function textItemsFromBlock(block) {
    if (block.caption_items && block.caption_items.length) {
      return block.caption_items.slice(0, 8).filter(function (row) {
        if (!row) return false;
        var text = String(row.text || "").trim();
        var role = String(row.role || "").trim();
        return text !== "" || role !== "";
      });
    }
    if (block.caption_text != null && String(block.caption_text).trim() !== "") {
      const item = textOverlayDefaults();
      item.text = block.caption_text;
      item.font = block.caption_font || "sans";
      item.font_custom = block.caption_font_custom || "";
      item.bold = !!block.caption_bold;
      item.italic = !!block.caption_italic;
      item.underline = !!block.caption_underline;
      item.size = block.caption_size != null ? block.caption_size : 28;
      item.color = block.caption_color || "#ffffff";
      item.stroke = block.caption_stroke != null ? block.caption_stroke : 0;
      item.stroke_color = block.caption_stroke_color || "#000000";
      item.bg = !!block.caption_bg;
      item.bg_color = block.caption_bg_color || "#000000";
      item.bg_opacity = block.caption_bg_opacity != null ? block.caption_bg_opacity : 55;
      item.bg_padding = block.caption_bg_padding != null ? block.caption_bg_padding : 8;
      item.bg_radius = block.caption_bg_radius != null ? block.caption_bg_radius : 4;
      item.bg_rotation = block.caption_bg_rotation != null ? block.caption_bg_rotation : (block.caption_rotation != null ? block.caption_rotation : 0);
      item.opacity = block.caption_opacity != null ? block.caption_opacity : 100;
      item.shadow = block.caption_shadow != null ? block.caption_shadow : 0;
      item.shadow_angle = block.caption_shadow_angle != null ? block.caption_shadow_angle : 135;
      item.shadow_blur = block.caption_shadow_blur != null ? block.caption_shadow_blur : 0;
      item.shadow_offset = block.caption_shadow_offset != null ? block.caption_shadow_offset : 4;
      item.rotation = block.caption_rotation != null ? block.caption_rotation : 0;
      item.mode = block.caption_mode === "fixed" ? "fixed" : "relative";
      item.left = block.caption_left != null ? block.caption_left : 4;
      item.top = block.caption_top != null ? block.caption_top : 4;
      return [item];
    }
    return [];
  }

  function imageItemsFromBlock(block) {
    if (block.caption_image_items && block.caption_image_items.length) {
      return block.caption_image_items.slice(0, 8);
    }
    return [];
  }

  /**
   * When "Apply rotation to image overlays" is checked, keep image overlay
   * rotation inputs in sync as the text Rotation ° value changes.
   */
  function syncApplyRotFromTextCard(textCard, listKey) {
    const box = textCard.querySelector("[data-k=apply_rot_overlay]");
    if (!box || !box.checked) return;
    const r = Number(cardVal(textCard, "rotation"));
    if (isNaN(r)) return;
    // Background rotation follows text rotation when checkbox is on.
    const bgRot = textCard.querySelector("[data-k=bg_rotation]");
    if (bgRot) bgRot.value = r;
    const imgList = $(listKey + "-image-list");
    if (!imgList) return;
    imgList.querySelectorAll(".emis-overlay-card [data-k=rotation]").forEach(function (inp) {
      inp.value = r;
    });
  }

  function bindApplyRotLive(listKey) {
    const textList = $(listKey + "-text-list");
    if (!textList) return;
    if (textList._emisApplyRotLive) return;
    textList._emisApplyRotLive = true;
    function onRotEvent(e) {
      const t = e.target;
      if (!t || !t.getAttribute) return;
      const k = t.getAttribute("data-k");
      if (k !== "rotation" && k !== "apply_rot_overlay") return;
      const card = t.closest(".emis-overlay-card");
      if (!card) return;
      if (k === "apply_rot_overlay") {
        if (!t.checked) return;
        syncApplyRotFromTextCard(card, listKey);
        return;
      }
      // rotation input changed
      const box = card.querySelector("[data-k=apply_rot_overlay]");
      if (!box || !box.checked) return;
      syncApplyRotFromTextCard(card, listKey);
    }
    textList.addEventListener("input", onRotEvent);
    textList.addEventListener("change", onRotEvent);
  }

  function cardVal(card, key) {
    const node = card.querySelector("[data-k='" + key + "']");
    if (!node) return "";
    if (node.type === "checkbox") return !!node.checked;
    if (node.type === "number") return Number(node.value);
    return node.value;
  }

  function readTextOverlays(listKey) {
    const list = $(listKey + "-text-list");
    if (!list) return [];
    const out = [];
    list.querySelectorAll(".emis-overlay-card").forEach(function (card) {
      out.push({
        text: cardVal(card, "text"),
        role: cardVal(card, "role") || "",
        font: cardVal(card, "font") || "sans",
        font_custom: (function () {
          var f = cardVal(card, "font") || "sans";
          var c = cardVal(card, "font_custom");
          return f === "custom" ? c : "";
        })(),
        bold: cardVal(card, "bold"),
        italic: cardVal(card, "italic"),
        underline: cardVal(card, "underline"),
        size: cardVal(card, "size") || 28,
        h_align: cardVal(card, "h_align") || "left",
        v_align: cardVal(card, "v_align") || "top",
        letter_spacing: cardVal(card, "letter_spacing") != null && cardVal(card, "letter_spacing") !== "" ? Number(cardVal(card, "letter_spacing")) : 0,
        line_height: cardVal(card, "line_height") != null && cardVal(card, "line_height") !== "" ? Number(cardVal(card, "line_height")) : 1.25,
        size_to_content: !!cardVal(card, "size_to_content"),
        adaptive_color: !!cardVal(card, "adaptive_color"),
        text_overflow: cardVal(card, "text_overflow") === "expand" ? "expand" : "wrap",
        color: cardVal(card, "color") || "#ffffff",
        color_alt: (function () {
          var auto = card.querySelector('[data-k="auto_alt_colors"]');
          var adaptive = card.querySelector('[data-k="adaptive_color"]');
          var el = card.querySelector('[data-k="color_alt"]');
          if ((auto && auto.checked) || (adaptive && adaptive.checked) || (el && el.getAttribute("data-emis-had-alt") === "1")) {
            return cardVal(card, "color_alt") || "";
          }
          return "";
        })(),
        stroke: cardVal(card, "stroke") || 0,
        stroke_color: cardVal(card, "stroke_color") || "#000000",
        stroke_opacity: cardVal(card, "stroke_opacity") != null && cardVal(card, "stroke_opacity") !== "" ? Number(cardVal(card, "stroke_opacity")) : 100,
        stroke_alt: (function () { var v = cardVal(card, "stroke_alt"); return v !== "" && v != null && !isNaN(Number(v)) ? Number(v) : ""; })(),
        stroke_opacity_alt: (function () { var v = cardVal(card, "stroke_opacity_alt"); return v !== "" && v != null && !isNaN(Number(v)) ? Number(v) : ""; })(),
        stroke_color_alt: (function () {
          var auto = card.querySelector('[data-k="auto_alt_colors"]');
          var adaptive = card.querySelector('[data-k="adaptive_color"]');
          var el = card.querySelector('[data-k="stroke_color_alt"]');
          if ((auto && auto.checked) || (adaptive && adaptive.checked) || (el && el.getAttribute("data-emis-had-alt") === "1")) {
            return cardVal(card, "stroke_color_alt") || "";
          }
          return "";
        })(),
        bg: cardVal(card, "bg"),
        bg_color: cardVal(card, "bg_color") || "#000000",
        bg_color_alt: (function () {
          var auto = card.querySelector('[data-k="auto_alt_colors"]');
          var adaptive = card.querySelector('[data-k="adaptive_color"]');
          var el = card.querySelector('[data-k="bg_color_alt"]');
          if ((auto && auto.checked) || (adaptive && adaptive.checked) || (el && el.getAttribute("data-emis-had-alt") === "1")) {
            return cardVal(card, "bg_color_alt") || "";
          }
          return "";
        })(),
        bg_opacity: cardVal(card, "bg_opacity") != null && cardVal(card, "bg_opacity") !== "" ? Number(cardVal(card, "bg_opacity")) : 55,
        bg_padding: cardVal(card, "bg_padding") != null && cardVal(card, "bg_padding") !== "" ? Number(cardVal(card, "bg_padding")) : 8,
        bg_radius: cardVal(card, "bg_radius") != null && cardVal(card, "bg_radius") !== "" ? Number(cardVal(card, "bg_radius")) : 4,
        bg_rotation: cardVal(card, "bg_rotation") != null && cardVal(card, "bg_rotation") !== "" ? Number(cardVal(card, "bg_rotation")) : 0,
        opacity: cardVal(card, "opacity") != null && cardVal(card, "opacity") !== "" ? Number(cardVal(card, "opacity")) : 100,
        shadow: cardVal(card, "shadow") != null && cardVal(card, "shadow") !== "" ? Number(cardVal(card, "shadow")) : 0,
        shadow_angle: cardVal(card, "shadow_angle") != null && cardVal(card, "shadow_angle") !== "" ? Number(cardVal(card, "shadow_angle")) : 135,
        shadow_blur: cardVal(card, "shadow_blur") != null && cardVal(card, "shadow_blur") !== "" ? Number(cardVal(card, "shadow_blur")) : 0,
        shadow_offset: cardVal(card, "shadow_offset") != null && cardVal(card, "shadow_offset") !== "" ? Number(cardVal(card, "shadow_offset")) : 4,
        shadow_alt: (function () { var v = cardVal(card, "shadow_alt"); return v !== "" && v != null && !isNaN(Number(v)) ? Number(v) : ""; })(),
        shadow_angle_alt: (function () { var v = cardVal(card, "shadow_angle_alt"); return v !== "" && v != null && !isNaN(Number(v)) ? Number(v) : ""; })(),
        shadow_blur_alt: (function () { var v = cardVal(card, "shadow_blur_alt"); return v !== "" && v != null && !isNaN(Number(v)) ? Number(v) : ""; })(),
        shadow_offset_alt: (function () { var v = cardVal(card, "shadow_offset_alt"); return v !== "" && v != null && !isNaN(Number(v)) ? Number(v) : ""; })(),
        rotation: cardVal(card, "rotation") != null && cardVal(card, "rotation") !== "" ? Number(cardVal(card, "rotation")) : 0,
        box_w: (function () { var v = cardVal(card, "box_w"); return v !== "" && v != null && !isNaN(Number(v)) ? Number(v) : null; })(),
        box_h: (function () { var v = cardVal(card, "box_h"); return v !== "" && v != null && !isNaN(Number(v)) ? Number(v) : null; })(),
        max_chars: cardVal(card, "max_chars") != null && cardVal(card, "max_chars") !== "" ? Number(cardVal(card, "max_chars")) : 0,
        max_lines: cardVal(card, "max_lines") != null && cardVal(card, "max_lines") !== "" ? Number(cardVal(card, "max_lines")) : 0,
        text_direction: cardVal(card, "text_direction") === "vertical" ? "vertical" : "horizontal",
        mode: cardVal(card, "mode") || "relative",
        left: cardVal(card, "left") != null && cardVal(card, "left") !== "" ? Number(cardVal(card, "left")) : 4,
        top: cardVal(card, "top") != null && cardVal(card, "top") !== "" ? Number(cardVal(card, "top")) : 4,
        float_pos: !!(card.querySelector("[data-k=float_pos]") && card.querySelector("[data-k=float_pos]").checked),
        float_x_min: cardVal(card, "float_x_min") != null && cardVal(card, "float_x_min") !== "" ? Number(cardVal(card, "float_x_min")) : -8,
        float_x_max: cardVal(card, "float_x_max") != null && cardVal(card, "float_x_max") !== "" ? Number(cardVal(card, "float_x_max")) : 8,
        float_y_min: cardVal(card, "float_y_min") != null && cardVal(card, "float_y_min") !== "" ? Number(cardVal(card, "float_y_min")) : -8,
        float_y_max: cardVal(card, "float_y_max") != null && cardVal(card, "float_y_max") !== "" ? Number(cardVal(card, "float_y_max")) : 8,
        apply_rot_overlay: !!cardVal(card, "apply_rot_overlay"),
      });
    });
    return out;
  }

  function readImageOverlays(listKey) {
    const list = $(listKey + "-image-list");
    if (!list) return [];
    const out = [];
    list.querySelectorAll(".emis-overlay-card").forEach(function (card) {
      const w = Number(cardVal(card, "width")) || 0;
      const h = Number(cardVal(card, "height")) || 0;
      let size = cardVal(card, "size") === "custom" ? "custom" : "original";
      if (w > 0 || h > 0) size = "custom";
      out.push({
        role: String(cardVal(card, "role") || "").trim(),
        url: String(cardVal(card, "url") || "").trim(),
        media_id: Number(cardVal(card, "media_id")) || 0,
        size: size,
        width: w,
        height: h,
        shape: cardVal(card, "shape") === "circle" ? "circle" : "rect",
        radius: Number(cardVal(card, "radius")) || 0,
        scale: Number(cardVal(card, "scale")) || 1,
        fit_x: Number(cardVal(card, "fit_x")),
        fit_y: Number(cardVal(card, "fit_y")),
        opacity: cardVal(card, "opacity") != null && cardVal(card, "opacity") !== "" ? Number(cardVal(card, "opacity")) : 100,
        rotation: cardVal(card, "rotation") != null && cardVal(card, "rotation") !== "" ? Number(cardVal(card, "rotation")) : 0,
        shadow: cardVal(card, "shadow") != null && cardVal(card, "shadow") !== "" ? Number(cardVal(card, "shadow")) : 0,
        shadow_angle: cardVal(card, "shadow_angle") != null && cardVal(card, "shadow_angle") !== "" ? Number(cardVal(card, "shadow_angle")) : 135,
        shadow_blur: cardVal(card, "shadow_blur") != null && cardVal(card, "shadow_blur") !== "" ? Number(cardVal(card, "shadow_blur")) : 8,
        shadow_offset: cardVal(card, "shadow_offset") != null && cardVal(card, "shadow_offset") !== "" ? Number(cardVal(card, "shadow_offset")) : 6,
        rel_width: cardVal(card, "rel_width") != null && cardVal(card, "rel_width") !== "" ? Number(cardVal(card, "rel_width")) : 0,
        rel_height: cardVal(card, "rel_height") != null && cardVal(card, "rel_height") !== "" ? Number(cardVal(card, "rel_height")) : 0,
        h_align: cardVal(card, "h_align") || "center",
        v_align: (function () { var v = String(cardVal(card, "v_align") || "middle"); return v === "center" ? "middle" : v; })(),
        mode: cardVal(card, "mode") === "fixed" ? "fixed" : "relative",
        left: Number(cardVal(card, "left")),
        top: Number(cardVal(card, "top")),
        float_pos: !!(card.querySelector("[data-k=float_pos]") && card.querySelector("[data-k=float_pos]").checked),
        float_x_min: cardVal(card, "float_x_min") != null && cardVal(card, "float_x_min") !== "" ? Number(cardVal(card, "float_x_min")) : -8,
        float_x_max: cardVal(card, "float_x_max") != null && cardVal(card, "float_x_max") !== "" ? Number(cardVal(card, "float_x_max")) : 8,
        float_y_min: cardVal(card, "float_y_min") != null && cardVal(card, "float_y_min") !== "" ? Number(cardVal(card, "float_y_min")) : -8,
        float_y_max: cardVal(card, "float_y_max") != null && cardVal(card, "float_y_max") !== "" ? Number(cardVal(card, "float_y_max")) : 8,
      });
    });
    return out;
  }

  function renderTextOverlays(listKey, items, renderOpts) {
    renderOpts = renderOpts || {};
    const list = $(listKey + "-text-list");
    if (!list) return;
    const prevCollapsed = [];
    list.querySelectorAll(".emis-overlay-card").forEach(function (c) {
      prevCollapsed.push(c.classList.contains("is-collapsed"));
    });
    // Empty array = no cards (do NOT inject a blank default — that made × look broken).
    const rows = Array.isArray(items) ? items : [];
    list.innerHTML = "";
    rows.forEach(function (item, i) {
      const d = Object.assign(textOverlayDefaults(), item);
      const card = document.createElement("div");
      card.className = "emis-overlay-card";
      var collapsed = true;
      if (typeof renderOpts.expandIndex === "number") {
        collapsed = i !== renderOpts.expandIndex;
      } else if (renderOpts.collapseStates && i < renderOpts.collapseStates.length) {
        collapsed = !!renderOpts.collapseStates[i];
      } else if (prevCollapsed.length === rows.length) {
        collapsed = !!prevCollapsed[i];
      }
      if (collapsed) card.classList.add("is-collapsed");
      card.innerHTML =
        '<div class="emis-overlay-card__bar"><strong>Text ' +
        (i + 1) +
        '</strong><span class="emis-overlay-card__actions">' +
        '<button type="button" class="emis-card-collapse" data-collapse-card title="' +
        (collapsed ? "Expand" : "Collapse") +
        '">' +
        (collapsed ? "▸" : "▾") +
        "</button>" +
        '<button type="button" class="emis-card-remove" data-del-text="' +
        listKey +
        '" title="Remove">×</button></span></div>' +
        '<div class="emis-overlay-card__body">' +
        '<label class="emis-caption-text">Text <textarea data-k="text" rows="4"></textarea></label>' +
        '<label>Layout role <select data-k="role">' + layoutRoleOptionsHtml(d.role, allowedRolesForListKey(listKey, "text")) + "</select></label>" +
        '<label>Font <select data-k="font">' + fontSelectOptionsHtml() + "</select></label>" +
        '<label class="emis-font-custom-row">Custom file <select data-k="font_custom"></select></label>' +
        '<label><input type="checkbox" data-k="bold" /> Bold</label>' +
        '<label><input type="checkbox" data-k="italic" /> Italic / cursive</label>' +
        '<label><input type="checkbox" data-k="underline" /> Underline</label>' +
        '<div class="emis-range"><span>Size px</span><label><input type="number" data-k="size" min="8" max="400" /></label></div>' +
        '<label>H align <select data-k="h_align"><option value="left">left</option><option value="center">center</option><option value="right">right</option></select></label>' +
        '<label>V align <select data-k="v_align"><option value="top">top</option><option value="middle">middle</option><option value="bottom">bottom</option></select></label>' +
        '<div class="emis-range"><span>Letter spacing px</span><label><input type="number" data-k="letter_spacing" min="-20" max="100" step="1" /></label></div>' +
        '<div class="emis-range"><span>Line height</span><label><input type="number" data-k="line_height" min="0.8" max="3" step="0.05" /></label></div>' +
        '<label><input type="checkbox" data-k="size_to_content" /> Size by content</label>' +
        '<label>Overflow <select data-k="text_overflow"><option value="wrap">wrap in box</option><option value="expand">expand</option></select></label>' +
        '<div class="emis-range"><span>Zone W %</span><label><input type="number" data-k="box_w" min="0" max="100" step="0.1" /></label></div>' +
        '<div class="emis-range"><span>Zone H %</span><label><input type="number" data-k="box_h" min="0" max="100" step="0.1" /></label></div>' +
        '<div class="emis-range"><span>Max chars</span><label><input type="number" data-k="max_chars" min="0" max="2000" step="1" /></label></div>' +
        '<div class="emis-range"><span>Max lines</span><label><input type="number" data-k="max_lines" min="0" max="40" step="1" /></label></div>' +
        '<label>Text direction <select data-k="text_direction"><option value="horizontal">horizontal</option><option value="vertical">vertical</option></select></label>' +
        '<div class="emis-color-pair emis-color-pair--fill">' +
        '<p class="description emis-color-pair__title"><strong>Fill colors</strong> — primary always; alternate only if Adaptive is on and primary is hard to read</p>' +
        '<label>Fill (primary) <input type="color" data-k="color" /></label>' +
        '<label>Fill (alternate) <input type="color" data-k="color_alt" /></label>' +
        '<span class="emis-alt-tools">' +
        '<label><input type="checkbox" data-k="auto_alt_colors" /> Auto-pick alternates</label>' +
        '<button type="button" class="button-link emis-recalc-alt" data-recalc-alt title="Recalculate alternate colors from primary">↻ Recalc</button>' +
        '</span>' +
        '<label><input type="checkbox" data-k="adaptive_color" /> Adaptive color (sample under this text)</label>' +
        '<p class="description">Client-only: with Auto-pick on, changing primary in the palette updates alternates. Recalc forces a one-shot pick. Adaptive may keep primary, switch to alt, soft plate ≤20%, or stroke veil (if stroke px > 0) — not soft plate and stroke together.</p>' +
        '</div>' +
        '<div class="emis-color-pair emis-color-pair--stroke">' +
        '<p class="description emis-color-pair__title"><strong>Stroke / outline</strong> — primary always; alternate only if Adaptive is on and primary pair is used</p>' +
        '<div class="emis-range"><span>Stroke px (primary)</span><label><input type="number" data-k="stroke" min="0" max="60" /></label></div>' +
        '<label>Stroke color (primary) <input type="color" data-k="stroke_color" /></label>' +
        '<div class="emis-range"><span>Stroke opacity % (primary)</span><label><input type="number" data-k="stroke_opacity" min="0" max="100" /></label></div>' +
        '<div class="emis-range"><span>Stroke px (alternate)</span><label><input type="number" data-k="stroke_alt" min="0" max="60" /></label></div>' +
        '<label>Stroke color (alternate) <input type="color" data-k="stroke_color_alt" /></label>' +
        '<div class="emis-range"><span>Stroke opacity % (alternate)</span><label><input type="number" data-k="stroke_opacity_alt" min="0" max="100" /></label></div>' +
        '</div>' +
        '<div class="emis-range"><span>Text opacity %</span><label><input type="number" data-k="opacity" min="0" max="100" /></label></div>' +
        '<div class="emis-color-pair emis-color-pair--shadow">' +
        '<p class="description emis-color-pair__title"><strong>Shadow</strong> — primary always; alternate only if Adaptive switches to alt pair</p>' +
        '<div class="emis-range"><span>Shadow strength 0–100 (primary)</span><label><input type="number" data-k="shadow" min="0" max="100" /></label></div>' +
        '<div class="emis-range"><span>Shadow angle ° (primary)</span><label><input type="number" data-k="shadow_angle" min="0" max="360" step="1" /></label></div>' +
        '<div class="emis-range"><span>Shadow blur px (primary)</span><label><input type="number" data-k="shadow_blur" min="0" max="50" /></label></div>' +
        '<div class="emis-range"><span>Shadow offset px (primary)</span><label><input type="number" data-k="shadow_offset" min="0" max="80" step="1" /></label></div>' +
        '<div class="emis-range"><span>Shadow strength (alternate)</span><label><input type="number" data-k="shadow_alt" min="0" max="100" /></label></div>' +
        '<div class="emis-range"><span>Shadow angle ° (alternate)</span><label><input type="number" data-k="shadow_angle_alt" min="0" max="360" step="1" /></label></div>' +
        '<div class="emis-range"><span>Shadow blur px (alternate)</span><label><input type="number" data-k="shadow_blur_alt" min="0" max="50" /></label></div>' +
        '<div class="emis-range"><span>Shadow offset px (alternate)</span><label><input type="number" data-k="shadow_offset_alt" min="0" max="80" step="1" /></label></div>' +
        '</div>' +
        '<div class="emis-range"><span>Rotation °</span><label><input type="number" data-k="rotation" min="0" max="360" step="1" /></label></div>' +
        '<label><input type="checkbox" data-k="apply_rot_overlay" /> Apply rotation to image overlays + background (syncs Rotation ° / Background rotation °)</label>' +
        '<label><input type="checkbox" data-k="bg" /> Background overlay</label>' +
        '<div class="emis-pipe-sub emis-color-pair emis-color-pair--bg">' +
        '<p class="description emis-color-pair__title"><strong>Background colors</strong></p>' +
        '<label>Plate (primary) <input type="color" data-k="bg_color" /></label>' +
        '<label>Plate (alternate) <input type="color" data-k="bg_color_alt" /></label>' +
        '<div class="emis-range"><span>Opacity %</span><label><input type="number" data-k="bg_opacity" min="0" max="100" /></label></div>' +
        '<div class="emis-range"><span>Padding px</span><label><input type="number" data-k="bg_padding" min="0" max="80" /></label></div>' +
        '<div class="emis-range"><span>Radius px</span><label><input type="number" data-k="bg_radius" min="0" max="80" /></label></div>' +
        '<div class="emis-range"><span>Background rotation °</span><label><input type="number" data-k="bg_rotation" min="0" max="360" step="1" /></label></div></div>' +
        '<label>Position <select data-k="mode"><option value="relative">% of image (0–100)</option><option value="fixed">pixels from top-left</option></select></label>' +
        '<div class="emis-range"><span>Left (% or px)</span><label><input type="number" data-k="left" step="0.1" min="-200" max="8000" /></label></div>' +
        '<div class="emis-range"><span>Top (% or px)</span><label><input type="number" data-k="top" step="0.1" min="-200" max="8000" /></label></div>' +
        '<label class="emis-check"><input type="checkbox" data-k="float_pos" /> Floating position (random px each render)</label>' +
        '<div class="emis-range"><span>Float X min px</span><label><input type="number" data-k="float_x_min" step="1" min="-500" max="500" /></label></div>' +
        '<div class="emis-range"><span>Float X max px</span><label><input type="number" data-k="float_x_max" step="1" min="-500" max="500" /></label></div>' +
        '<div class="emis-range"><span>Float Y min px</span><label><input type="number" data-k="float_y_min" step="1" min="-500" max="500" /></label></div>' +
        '<div class="emis-range"><span>Float Y max px</span><label><input type="number" data-k="float_y_max" step="1" min="-500" max="500" /></label></div>';
      card.querySelector("[data-k=text]").value = d.text;
      const roleEl = card.querySelector("[data-k=role]");
      if (roleEl) {
        roleEl.value = d.role || "";
        roleEl.addEventListener("input", function () {
          applyRoleLock(card);
        });
        roleEl.addEventListener("change", function () {
          applyRoleLock(card);
          const sel = layoutPresetSelectForListKey(listKey);
          const pid = sel ? String(sel.value || "").trim() : "";
          if (!pid) return;
          fetchPresetById(pid)
            .then(function () {
              applyPresetForCardRole(card, listKey);
            })
            .catch(function () {
              applyPresetForCardRole(card, listKey);
            });
        });
      }
      card.querySelector("[data-k=font]").value = d.font;
      fillFontSelect(card.querySelector("[data-k=font_custom]"), d.font_custom);
      bindFontCustomSync(card);
      applyRoleLock(card);
      card.querySelector("[data-k=bold]").checked = !!d.bold;
      card.querySelector("[data-k=italic]").checked = !!d.italic;
      if (card.querySelector("[data-k=underline]")) card.querySelector("[data-k=underline]").checked = !!d.underline;
      card.querySelector("[data-k=size]").value = d.size;
      if (card.querySelector("[data-k=h_align]")) card.querySelector("[data-k=h_align]").value = d.h_align || "left";
      if (card.querySelector("[data-k=v_align]")) card.querySelector("[data-k=v_align]").value = d.v_align || "top";
      if (card.querySelector("[data-k=letter_spacing]")) card.querySelector("[data-k=letter_spacing]").value = d.letter_spacing != null ? d.letter_spacing : 0;
      if (card.querySelector("[data-k=line_height]")) card.querySelector("[data-k=line_height]").value = d.line_height != null ? d.line_height : 1.25;
      if (card.querySelector("[data-k=size_to_content]")) card.querySelector("[data-k=size_to_content]").checked = !!d.size_to_content;
      if (card.querySelector("[data-k=text_overflow]")) card.querySelector("[data-k=text_overflow]").value = d.text_overflow === "expand" ? "expand" : "wrap";
      if (card.querySelector("[data-k=box_w]")) card.querySelector("[data-k=box_w]").value = d.box_w != null && d.box_w !== "" ? d.box_w : "";
      if (card.querySelector("[data-k=box_h]")) card.querySelector("[data-k=box_h]").value = d.box_h != null && d.box_h !== "" ? d.box_h : "";
      if (card.querySelector("[data-k=max_chars]")) card.querySelector("[data-k=max_chars]").value = d.max_chars != null ? d.max_chars : 0;
      if (card.querySelector("[data-k=max_lines]")) card.querySelector("[data-k=max_lines]").value = d.max_lines != null ? d.max_lines : 0;
      if (card.querySelector("[data-k=text_direction]")) card.querySelector("[data-k=text_direction]").value = d.text_direction === "vertical" ? "vertical" : "horizontal";
      card.querySelector("[data-k=color]").value = d.color || "#ffffff";
      if (card.querySelector("[data-k=color_alt]")) {
        var ca = card.querySelector("[data-k=color_alt]");
        if (d.color_alt) {
          ca.value = d.color_alt;
          ca.setAttribute("data-emis-had-alt", "1");
        } else {
          ca.value = suggestAltFill(d.color || "#ffffff");
          ca.removeAttribute("data-emis-had-alt");
        }
      }
      if (card.querySelector("[data-k=adaptive_color]")) {
        card.querySelector("[data-k=adaptive_color]").checked = !!d.adaptive_color;
      }
      card.querySelector("[data-k=stroke]").value = d.stroke;
      card.querySelector("[data-k=stroke_color]").value = d.stroke_color;
      if (card.querySelector("[data-k=stroke_opacity]")) {
        card.querySelector("[data-k=stroke_opacity]").value = d.stroke_opacity != null ? d.stroke_opacity : 100;
      }
      if (card.querySelector("[data-k=stroke_alt]")) {
        card.querySelector("[data-k=stroke_alt]").value = d.stroke_alt !== "" && d.stroke_alt != null ? d.stroke_alt : "";
      }
      if (card.querySelector("[data-k=stroke_opacity_alt]")) {
        card.querySelector("[data-k=stroke_opacity_alt]").value = d.stroke_opacity_alt !== "" && d.stroke_opacity_alt != null ? d.stroke_opacity_alt : "";
      }
      if (card.querySelector("[data-k=stroke_color_alt]")) {
        var sca = card.querySelector("[data-k=stroke_color_alt]");
        if (d.stroke_color_alt) {
          sca.value = d.stroke_color_alt;
          sca.setAttribute("data-emis-had-alt", "1");
        } else {
          sca.value = suggestAltFill(d.stroke_color || "#000000");
          sca.removeAttribute("data-emis-had-alt");
        }
      }
      card.querySelector("[data-k=opacity]").value = d.opacity != null ? d.opacity : 100;
      card.querySelector("[data-k=shadow]").value = d.shadow != null ? d.shadow : 0;
      card.querySelector("[data-k=shadow_angle]").value = d.shadow_angle != null ? d.shadow_angle : 135;
      card.querySelector("[data-k=shadow_blur]").value = d.shadow_blur != null ? d.shadow_blur : 0;
      if (card.querySelector("[data-k=shadow_offset]")) card.querySelector("[data-k=shadow_offset]").value = d.shadow_offset != null ? d.shadow_offset : 4;
      if (card.querySelector("[data-k=shadow_alt]")) card.querySelector("[data-k=shadow_alt]").value = d.shadow_alt !== "" && d.shadow_alt != null ? d.shadow_alt : "";
      if (card.querySelector("[data-k=shadow_angle_alt]")) card.querySelector("[data-k=shadow_angle_alt]").value = d.shadow_angle_alt !== "" && d.shadow_angle_alt != null ? d.shadow_angle_alt : "";
      if (card.querySelector("[data-k=shadow_blur_alt]")) card.querySelector("[data-k=shadow_blur_alt]").value = d.shadow_blur_alt !== "" && d.shadow_blur_alt != null ? d.shadow_blur_alt : "";
      if (card.querySelector("[data-k=shadow_offset_alt]")) card.querySelector("[data-k=shadow_offset_alt]").value = d.shadow_offset_alt !== "" && d.shadow_offset_alt != null ? d.shadow_offset_alt : "";
      card.querySelector("[data-k=rotation]").value = d.rotation != null ? d.rotation : 0;
      if (card.querySelector("[data-k=apply_rot_overlay]")) {
        card.querySelector("[data-k=apply_rot_overlay]").checked = !!d.apply_rot_overlay;
      }
      card.querySelector("[data-k=bg]").checked = !!d.bg;
      card.querySelector("[data-k=bg_color]").value = d.bg_color || "#000000";
      if (card.querySelector("[data-k=bg_color_alt]")) {
        var bga = card.querySelector("[data-k=bg_color_alt]");
        if (d.bg_color_alt) {
          bga.value = d.bg_color_alt;
          bga.setAttribute("data-emis-had-alt", "1");
        } else {
          bga.value = suggestAltBg(d.bg_color || "#000000");
          bga.removeAttribute("data-emis-had-alt");
        }
      }
      card.querySelector("[data-k=bg_opacity]").value = d.bg_opacity;
      card.querySelector("[data-k=bg_padding]").value = d.bg_padding;
      card.querySelector("[data-k=bg_radius]").value = d.bg_radius;
      if (card.querySelector("[data-k=bg_rotation]")) card.querySelector("[data-k=bg_rotation]").value = d.bg_rotation != null ? d.bg_rotation : 0;
      card.querySelector("[data-k=mode]").value = d.mode;
      card.querySelector("[data-k=left]").value = d.left;
      card.querySelector("[data-k=top]").value = d.top;
      if (card.querySelector("[data-k=float_pos]")) card.querySelector("[data-k=float_pos]").checked = !!d.float_pos;
      if (card.querySelector("[data-k=float_x_min]")) card.querySelector("[data-k=float_x_min]").value = d.float_x_min != null ? d.float_x_min : -8;
      if (card.querySelector("[data-k=float_x_max]")) card.querySelector("[data-k=float_x_max]").value = d.float_x_max != null ? d.float_x_max : 8;
      if (card.querySelector("[data-k=float_y_min]")) card.querySelector("[data-k=float_y_min]").value = d.float_y_min != null ? d.float_y_min : -8;
      if (card.querySelector("[data-k=float_y_max]")) card.querySelector("[data-k=float_y_max]").value = d.float_y_max != null ? d.float_y_max : 8;
      applyRoleLock(card);
      list.appendChild(card);
    });
    bindAutoAltColorsOnList(list);
  }

  function renderImageOverlays(listKey, items, renderOpts) {
    renderOpts = renderOpts || {};
    const list = $(listKey + "-image-list");
    if (!list) return;
    const prevCollapsed = [];
    list.querySelectorAll(".emis-overlay-card").forEach(function (c) {
      prevCollapsed.push(c.classList.contains("is-collapsed"));
    });
    list.innerHTML = "";
    (items || []).forEach(function (item, i) {
      const d = Object.assign(imageOverlayDefaults(), item);
      const card = document.createElement("div");
      card.className = "emis-overlay-card";
      var collapsed = true;
      var rowsLen = (items || []).length;
      if (typeof renderOpts.expandIndex === "number") {
        collapsed = i !== renderOpts.expandIndex;
      } else if (renderOpts.collapseStates && i < renderOpts.collapseStates.length) {
        collapsed = !!renderOpts.collapseStates[i];
      } else if (prevCollapsed.length === rowsLen) {
        collapsed = !!prevCollapsed[i];
      }
      if (collapsed) card.classList.add("is-collapsed");
      card.innerHTML =
        '<div class="emis-overlay-card__bar"><strong>Image ' +
        (i + 1) +
        '</strong><span class="emis-overlay-card__actions">' +
        '<button type="button" class="emis-card-collapse" data-collapse-card title="' +
        (collapsed ? "Expand" : "Collapse") +
        '">' +
        (collapsed ? "▸" : "▾") +
        "</button>" +
        '<button type="button" class="emis-card-remove" data-del-image="' +
        listKey +
        '" title="Remove">×</button></span></div>' +
        '<div class="emis-overlay-card__body">' +
        '<label>Layout role <select data-k="role">' + layoutRoleOptionsHtml(d.role, allowedRolesForListKey(listKey, "image")) + "</select></label>" +
        '<label>URL <input type="url" data-k="url" placeholder="https://" /></label>' +
        '<label>Media ID <input type="number" data-k="media_id" min="0" /></label>' +
        '<p class="description emis-role-hint" style="display:none">Position/size may be set by Smart Layout preset when role matches.</p>' +
        '<label>Size <select data-k="size"><option value="original">original</option><option value="custom">custom width/height</option></select></label>' +
        '<div class="emis-overlay-dims"><div class="emis-range"><span>Width px (0 = auto)</span><label><input type="number" data-k="width" min="0" max="4000" /></label></div>' +
        '<div class="emis-range"><span>Height px (0 = auto)</span><label><input type="number" data-k="height" min="0" max="4000" /></label></div></div>' +
        '<div class="emis-range"><span>Rel width % (layout)</span><label><input type="number" data-k="rel_width" min="0" max="100" step="0.1" /></label></div>' +
        '<div class="emis-range"><span>Rel height % (layout)</span><label><input type="number" data-k="rel_height" min="0" max="100" step="0.1" /></label></div>' +
        '<label>H align <select data-k="h_align"><option value="left">left</option><option value="center">center</option><option value="right">right</option></select></label>' +
        '<label>V align <select data-k="v_align"><option value="top">top</option><option value="middle">middle</option><option value="bottom">bottom</option></select></label>' +
        '<label>Shape <select data-k="shape"><option value="rect">rectangle</option><option value="circle">circle (crop)</option></select></label>' +
        '<div class="emis-overlay-radius emis-range"><span>Corner radius px</span><label><input type="number" data-k="radius" min="0" max="400" /></label></div>' +
        '<div class="emis-range"><span>Scale inside shape (1=cover)</span><label><input type="number" data-k="scale" min="1" max="8" step="0.1" /></label></div>' +
        '<div class="emis-range"><span>Content X % inside shape</span><label><input type="number" data-k="fit_x" min="0" max="100" step="1" /></label></div>' +
        '<div class="emis-range"><span>Content Y % inside shape</span><label><input type="number" data-k="fit_y" min="0" max="100" step="1" /></label></div>' +
        '<div class="emis-range"><span>Opacity %</span><label><input type="number" data-k="opacity" min="0" max="100" /></label></div>' +
        '<div class="emis-range"><span>Rotation °</span><label><input type="number" data-k="rotation" min="0" max="360" step="1" /></label></div>' +
        '<div class="emis-range"><span>Shadow 0–100</span><label><input type="number" data-k="shadow" min="0" max="100" /></label></div>' +
        '<div class="emis-range"><span>Shadow angle °</span><label><input type="number" data-k="shadow_angle" min="0" max="360" step="1" /></label></div>' +
        '<div class="emis-range"><span>Shadow blur px</span><label><input type="number" data-k="shadow_blur" min="0" max="40" /></label></div>' +
        '<div class="emis-range"><span>Shadow offset px</span><label><input type="number" data-k="shadow_offset" min="0" max="80" step="1" /></label></div>' +
        '<label>Position <select data-k="mode"><option value="relative">% of image (0–100)</option><option value="fixed">pixels from top-left</option></select></label>' +
        '<div class="emis-range"><span>Left (% or px)</span><label><input type="number" data-k="left" step="0.1" min="-200" max="8000" /></label></div>' +
        '<div class="emis-range"><span>Top (% or px)</span><label><input type="number" data-k="top" step="0.1" min="-200" max="8000" /></label></div>' +
        '<label class="emis-check"><input type="checkbox" data-k="float_pos" /> Floating position (random px each render)</label>' +
        '<div class="emis-range"><span>Float X min px</span><label><input type="number" data-k="float_x_min" step="1" min="-500" max="500" /></label></div>' +
        '<div class="emis-range"><span>Float X max px</span><label><input type="number" data-k="float_x_max" step="1" min="-500" max="500" /></label></div>' +
        '<div class="emis-range"><span>Float Y min px</span><label><input type="number" data-k="float_y_min" step="1" min="-500" max="500" /></label></div>' +
        '<div class="emis-range"><span>Float Y max px</span><label><input type="number" data-k="float_y_max" step="1" min="-500" max="500" /></label></div>';
      if (card.querySelector("[data-k=role]")) {
        const re = card.querySelector("[data-k=role]");
        re.value = d.role || "";
        re.addEventListener("input", function () {
          applyRoleLockImage(card);
        });
        re.addEventListener("change", function () {
          applyRoleLockImage(card);
          const sel = layoutPresetSelectForListKey(listKey);
          const pid = sel ? String(sel.value || "").trim() : "";
          if (!pid) return;
          fetchPresetById(pid)
            .then(function () {
              applyPresetForCardRole(card, listKey);
            })
            .catch(function () {
              applyPresetForCardRole(card, listKey);
            });
        });
      }
      card.querySelector("[data-k=url]").value = d.url;
      card.querySelector("[data-k=media_id]").value = d.media_id;
      card.querySelector("[data-k=size]").value = d.size;
      card.querySelector("[data-k=width]").value = d.width;
      card.querySelector("[data-k=height]").value = d.height;
      if (card.querySelector("[data-k=rel_width]")) card.querySelector("[data-k=rel_width]").value = d.rel_width != null ? d.rel_width : 0;
      if (card.querySelector("[data-k=rel_height]")) card.querySelector("[data-k=rel_height]").value = d.rel_height != null ? d.rel_height : 0;
      if (card.querySelector("[data-k=h_align]")) card.querySelector("[data-k=h_align]").value = d.h_align || "center";
      if (card.querySelector("[data-k=v_align]")) {
        var va = d.v_align || "middle";
        if (va === "center") va = "middle";
        card.querySelector("[data-k=v_align]").value = va;
      }
      card.querySelector("[data-k=shape]").value = d.shape;
      card.querySelector("[data-k=radius]").value = d.radius;
      card.querySelector("[data-k=scale]").value = d.scale;
      card.querySelector("[data-k=fit_x]").value = d.fit_x;
      card.querySelector("[data-k=fit_y]").value = d.fit_y;
      card.querySelector("[data-k=opacity]").value = d.opacity != null ? d.opacity : 100;
      card.querySelector("[data-k=rotation]").value = d.rotation != null ? d.rotation : 0;
      if (card.querySelector("[data-k=shadow]")) {
        card.querySelector("[data-k=shadow]").value = d.shadow != null ? d.shadow : 0;
        card.querySelector("[data-k=shadow_angle]").value = d.shadow_angle != null ? d.shadow_angle : 135;
        card.querySelector("[data-k=shadow_blur]").value = d.shadow_blur != null ? d.shadow_blur : 8;
        if (card.querySelector("[data-k=shadow_offset]")) card.querySelector("[data-k=shadow_offset]").value = d.shadow_offset != null ? d.shadow_offset : 6;
      }
      card.querySelector("[data-k=mode]").value = d.mode;
      card.querySelector("[data-k=left]").value = d.left;
      card.querySelector("[data-k=top]").value = d.top;
      if (card.querySelector("[data-k=float_pos]")) card.querySelector("[data-k=float_pos]").checked = !!d.float_pos;
      if (card.querySelector("[data-k=float_x_min]")) card.querySelector("[data-k=float_x_min]").value = d.float_x_min != null ? d.float_x_min : -8;
      if (card.querySelector("[data-k=float_x_max]")) card.querySelector("[data-k=float_x_max]").value = d.float_x_max != null ? d.float_x_max : 8;
      if (card.querySelector("[data-k=float_y_min]")) card.querySelector("[data-k=float_y_min]").value = d.float_y_min != null ? d.float_y_min : -8;
      if (card.querySelector("[data-k=float_y_max]")) card.querySelector("[data-k=float_y_max]").value = d.float_y_max != null ? d.float_y_max : 8;
      list.appendChild(card);
    });
  }

  function bindOverlayLists(ch) {
    bindOverlayListKey("emis-set-" + ch, {
      onChange: function () {
        previewCaptionChannel(ch);
        syncPipeline();
      },
      addTextAttr: "data-add-text",
      addImageAttr: "data-add-image",
      addValue: ch,
    });
  }

  function bindPageOverlayLists(listKey) {
    bindOverlayListKey(listKey, {
      onChange: function () {
        const ch = pagePrefixToChannel(listKey);
        if (ch) previewCaptionChannel(ch);
        // Do NOT savePrefs here — page overlays are request-only (Save/Generate/Apply).
        // Settings caption_items stay until edited on the Settings page.
      },
      addTextAttr: "data-add-text-list",
      addImageAttr: "data-add-image-list",
      addValue: listKey,
    });
  }

  /**
   * Delete/collapse via capture-phase delegation.
   * Survives re-render, role-lock, and disabled field sweeps in syncPipeline.
   */
  function bindOverlayDeleteDelegation() {
    if (window._emisOverlayDelBound) return;
    window._emisOverlayDelBound = true;
    document.addEventListener(
      "click",
      function (e) {
        var t = e.target;
        if (!t) return;
        // Text node click inside button → use parentElement
        if (t.nodeType === 3) t = t.parentElement;
        if (!t || !t.closest) return;
        var collapse = t.closest("[data-collapse-card]");
        if (collapse) {
          e.preventDefault();
          e.stopPropagation();
          var ccard = collapse.closest(".emis-overlay-card");
          if (!ccard) return;
          ccard.classList.toggle("is-collapsed");
          collapse.textContent = ccard.classList.contains("is-collapsed") ? "▸" : "▾";
          collapse.title = ccard.classList.contains("is-collapsed") ? "Expand" : "Collapse";
          return;
        }
        var btn = t.closest("[data-del-image], [data-del-text]");
        if (!btn) return;
        e.preventDefault();
        e.stopPropagation();
        var isImage = btn.hasAttribute("data-del-image");
        var listKey = isImage
          ? btn.getAttribute("data-del-image")
          : btn.getAttribute("data-del-text");
        if (!listKey) return;
        var listId = listKey + (isImage ? "-image-list" : "-text-list");
        var list = document.getElementById(listId);
        var card = btn.closest(".emis-overlay-card");
        if (!card) return;
        card.remove();
        var left = isImage ? readImageOverlays(listKey) : readTextOverlays(listKey);
        if (isImage) {
          renderImageOverlays(listKey, left, {});
        } else {
          renderTextOverlays(listKey, left.length ? left : [], {});
        }
        if (listKey.indexOf("emis-set-") === 0) {
          var ch = listKey.replace(/^emis-set-/, "");
          if (typeof bindOverlayLists === "function") bindOverlayLists(ch);
          if (typeof syncPipeline === "function") syncPipeline();
          else if (typeof previewCaptionChannel === "function") previewCaptionChannel(ch);
        } else {
          if (typeof bindPageOverlayLists === "function") bindPageOverlayLists(listKey);
          if (typeof setPageOverlayEnabled === "function") setPageOverlayEnabled(listKey);
          var pch = typeof pagePrefixToChannel === "function" ? pagePrefixToChannel(listKey) : "";
          if (pch && typeof previewCaptionChannel === "function") previewCaptionChannel(pch);
        }
      },
      true
    );
  }

  function bindOverlayListKey(listKey, opts) {

    opts = opts || {};
    const onChange = opts.onChange || function () {};
    const addTextSel = opts.addTextAttr
      ? document.querySelector("[" + opts.addTextAttr + '="' + opts.addValue + '"]')
      : null;
    const addImageSel = opts.addImageAttr
      ? document.querySelector("[" + opts.addImageAttr + '="' + opts.addValue + '"]')
      : null;
    const resetTextSel = document.querySelector('[data-reset-text-list="' + listKey + '"]');
    const resetImageSel = document.querySelector('[data-reset-image-list="' + listKey + '"]');
    // Settings channel id is "pick"|"generate"|"library"; page prefix is "emis-pick" etc.
    const settingsResetText = document.querySelector('[data-reset-text="' + (opts.addValue || "") + '"]');
    const settingsResetImage = document.querySelector('[data-reset-image="' + (opts.addValue || "") + '"]');
    if (addTextSel) {
      addTextSel.onclick = function () {
        const items = readTextOverlays(listKey);
        if (items.length >= 8) return;
        items.push(textOverlayDefaults());
        renderTextOverlays(listKey, items, { expandIndex: items.length - 1 });
        bindOverlayListKey(listKey, opts);
        onChange();
      };
    }
    if (addImageSel) {
      addImageSel.onclick = function () {
        const items = readImageOverlays(listKey);
        if (items.length >= 8) return;
        items.push(imageOverlayDefaults());
        renderImageOverlays(listKey, items, { expandIndex: items.length - 1 });
        bindOverlayListKey(listKey, opts);
        onChange();
      };
    }
    function resetTextFromSettings() {
      const ch = pagePrefixToChannel(listKey) || opts.addValue || "";
      const pipes = (settings && settings.pipelines) || {};
      const block = pipes[ch] || {};
      const items = textItemsFromBlock(block);
      renderTextOverlays(listKey, items.length ? items : []);
      const textList = $(listKey + "-text-list");
      if (textList) textList._emisSeeded = true;
      bindOverlayListKey(listKey, opts);
      onChange();
    }
    function resetImageFromSettings() {
      const ch = pagePrefixToChannel(listKey) || opts.addValue || "";
      const pipes = (settings && settings.pipelines) || {};
      const block = pipes[ch] || {};
      const items = imageItemsFromBlock(block);
      renderImageOverlays(listKey, items.length ? items : []);
      const imageList = $(listKey + "-image-list");
      if (imageList) imageList._emisSeeded = true;
      bindOverlayListKey(listKey, opts);
      onChange();
    }
    function clearTextList() {
      renderTextOverlays(listKey, []);
      bindOverlayListKey(listKey, opts);
      onChange();
    }
    function clearImageList() {
      renderImageOverlays(listKey, []);
      bindOverlayListKey(listKey, opts);
      onChange();
    }
    // Page lists: Reset = reload Settings for that channel.
    if (resetTextSel) resetTextSel.onclick = resetTextFromSettings;
    if (resetImageSel) resetImageSel.onclick = resetImageFromSettings;
    // Settings lists: Reset = clear to empty (factory empty, not page override).
    if (settingsResetText) {
      settingsResetText.onclick = function () {
        if (listKey.indexOf("emis-set-") === 0) clearTextList();
        else resetTextFromSettings();
      };
    }
    if (settingsResetImage) {
      settingsResetImage.onclick = function () {
        if (listKey.indexOf("emis-set-") === 0) clearImageList();
        else resetImageFromSettings();
      };
    }
    function bindCardChrome(list) {
      if (!list) return;
      list.querySelectorAll("[data-collapse-card]").forEach(function (btn) {
        btn.onclick = function (e) {
          e.preventDefault();
          e.stopPropagation();
          const card = btn.closest(".emis-overlay-card");
          if (!card) return;
          card.classList.toggle("is-collapsed");
          btn.textContent = card.classList.contains("is-collapsed") ? "▸" : "▾";
          btn.title = card.classList.contains("is-collapsed") ? "Expand" : "Collapse";
        };
      });
    }
    const textList = $(listKey + "-text-list");
    if (textList) {
      bindCardChrome(textList);
      textList.querySelectorAll("[data-del-text]").forEach(function (btn) {
        btn.onclick = function (e) {
          e.preventDefault();
          e.stopPropagation();
          const card = btn.closest(".emis-overlay-card");
          const cards = Array.prototype.slice.call(textList.querySelectorAll(".emis-overlay-card"));
          const idx = card ? cards.indexOf(card) : -1;
          const states = cards.map(function (c) { return c.classList.contains("is-collapsed"); });
          if (idx >= 0) states.splice(idx, 1);
          if (card) card.remove();
          const left = readTextOverlays(listKey);
          renderTextOverlays(listKey, left.length ? left : [], { collapseStates: states });
          bindOverlayListKey(listKey, opts);
          onChange();
        };
      });
      textList.onchange = onChange;
      bindApplyRotLive(listKey);
    }
    const imageList = $(listKey + "-image-list");
    if (imageList) {
      bindCardChrome(imageList);
      imageList.querySelectorAll("[data-del-image]").forEach(function (btn) {
        btn.onclick = function (e) {
          e.preventDefault();
          e.stopPropagation();
          const card = btn.closest(".emis-overlay-card");
          if (!card) return;
          // Remove from DOM first, then rebuild from remaining cards only.
          card.remove();
          const left = readImageOverlays(listKey);
          renderImageOverlays(listKey, left, {});
          bindOverlayListKey(listKey, opts);
          onChange();
        };
      });
      imageList.onchange = onChange;
    }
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

    // Image engines (Imagick / GD) — required for strip, unify, overlays.
    const engines = view.engines || {};
    const engBox = group("Image engines", "engines", false);
    const imagickOk = !!engines.imagick;
    const gdOk = !!engines.gd;
    const active = engines.active || "none";
    const engNotes = Array.isArray(engines.notes) ? engines.notes : [];
    let engHtml =
      '<p class="description">Strip metadata, Unify pixels, text/image overlays and shadows need an image engine on the server.</p>' +
      '<ul class="emis-engine-list">' +
      '<li class="' +
      (imagickOk ? "emis-engine-ok" : "emis-engine-bad") +
      '"><strong>Imagick</strong> — ' +
      (imagickOk ? "installed (preferred)" : "NOT installed") +
      ". Best quality, native rotation and drop-shadow for overlays.</li>" +
      '<li class="' +
      (gdOk ? "emis-engine-ok" : "emis-engine-bad") +
      '"><strong>GD</strong> — ' +
      (gdOk ? "installed (fallback)" : "NOT installed") +
      ". Works for strip/unify/overlays; shadow is approximate.</li>" +
      '<li><strong>Active now:</strong> ' +
      (active === "imagick" ? "Imagick" : active === "gd" ? "GD" : "none — install php-imagick or php-gd") +
      "</li></ul>";
    if (!imagickOk) {
      engHtml +=
        '<p class="emis-engine-hint"><strong>Recommended:</strong> install the PHP Imagick extension (<code>php-imagick</code>) and restart PHP-FPM/Apache. Without it, overlay shadows and some effects are weaker or missing.</p>';
    }
    if (!imagickOk && !gdOk) {
      engHtml +=
        '<p class="emis-engine-hint emis-engine-critical"><strong>Required:</strong> install <code>php-imagick</code> or <code>php-gd</code>. Until then strip/unify/overlays cannot run.</p>';
    }
    if (engNotes.length) {
      engHtml +=
        '<ul class="emis-engine-notes">' +
        engNotes
          .map(function (n) {
            return "<li>" + String(n).replace(/</g, "&lt;") + "</li>";
          })
          .join("") +
        "</ul>";
    }
    engBox.insertAdjacentHTML("beforeend", engHtml);

    // Caption stroke engine — global Imagick quality/speed tradeoff.
    const strokeBox = group("Caption stroke engine", "stroke-engine", false);
    const strokeNativeMax = view.stroke_native_max != null ? Number(view.stroke_native_max) : 11;
    const strokeMethod = view.stroke_thick_method || "native";
    strokeBox.insertAdjacentHTML(
      "beforeend",
      '<p class="description">Controls how thick text outlines are drawn (Imagick). Thin strokes are always fast native. Choose what happens above the threshold.</p>' +
        '<div class="emis-range"><span>Native stroke up to (px)</span>' +
        '<label><input type="number" id="emis-set-stroke-native-max" min="0" max="60" value="' +
        strokeNativeMax +
        '" /></label></div>' +
        '<p class="description">Up to this thickness always use fast native Imagick stroke. Recommended: 11 (or higher). Set 60 to force native for all strokes.</p>' +
        '<label>Method for thicker strokes</label>' +
        '<select id="emis-set-stroke-thick-method">' +
        '<option value="native"' +
        (strokeMethod === "native" ? " selected" : "") +
        '>★ native — path stroke + fill on top (recommended, fast)</option>' +
        '<option value="morphology"' +
        (strokeMethod === "morphology" ? " selected" : "") +
        ">morphology — dilate alpha mask (smooth halo, medium speed)</option>" +
        '<option value="ring"' +
        (strokeMethod === "ring" ? " selected" : "") +
        ">ring — multi-offset outer ring (legacy, very slow at 10+)</option>" +
        "</select>" +
        '<p class="description">Ordered light → heavy. <strong>native</strong> is ImageMagick best practice and matches thin-stroke quality. Use <strong>ring</strong> only if you need a perfectly hollow outline and accept long render times.</p>'
    );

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
      // Collapsible block for Unify sub-checkboxes (crop/rotate/resize/…).
      return (
        '<div class="emis-unify-collapse" data-unify-collapse="' +
        ch +
        '">' +
        '<button type="button" class="button-link emis-unify-collapse__toggle" data-unify-toggle="' +
        ch +
        '" aria-expanded="true">' +
        '<span class="emis-unify-collapse__caret">▾</span> Unify options (crop, rotate, resize…)' +
        "</button>" +
        '<div class="emis-pipeline emis-unify-collapse__body" id="emis-set-' +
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
        "</div></div></div>"
      );
    }

    function captionFields(ch) {
      const p = "emis-set-" + ch + "-";
      return (
        pipeItem(
          p + "caption",
          "Text overlays",
          '<div class="emis-caption-fields" id="emis-set-' +
            ch +
            '-caption-fields">' +
            '<p class="description">Drawn after unify. Max 8. Empty while on = none. MCP captions[] only (no legacy caption_text). Upload TTF/OTF in Caption fonts.</p>' +
            '<div class="emis-overlay-list" id="emis-set-' +
            ch +
            '-text-list"></div>' +
            '<p class="emis-overlay-actions">' +
            '<button type="button" class="button" data-add-text="' +
            ch +
            '">+ Text</button> ' +
            '<button type="button" class="button" data-reset-text="' +
            ch +
            '" title="Clear text overlays to empty">Reset</button>' +
            "</p>" +
            "</div>"
        ) +
        pipeItem(
          p + "caption-image",
          "Image overlays",
          '<div class="emis-caption-fields" id="emis-set-' +
            ch +
            '-image-fields">' +
            '<p class="description">Logos/photos (max 8). URL or media ID. MCP caption_images[] only. Empty while on = none.</p>' +
            '<div class="emis-overlay-list" id="emis-set-' +
            ch +
            '-image-list"></div>' +
            '<p class="emis-overlay-actions">' +
            '<button type="button" class="button" data-add-image="' +
            ch +
            '">+ Image</button> ' +
            '<button type="button" class="button" data-reset-image="' +
            ch +
            '" title="Clear image overlays to empty">Reset</button>' +
            "</p>" +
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
          '<label><input type="checkbox" id="emis-set-' +
          ch +
          '-create-new" /> Create new file (keep original/raw; write processed as new media; Generate forces save)</label>' +
          '<div class="emis-pipe-item emis-settings-layout-block"><span class="emis-pipe-item__label">Smart Layout (separate from free overlays)</span>' +
          '<label><input type="checkbox" id="emis-set-' +
          ch +
          '-layout-enabled" /> Use layout preset for this channel</label>' +
          '<label>Preset <select id="emis-set-' +
          ch +
          '-layout-preset"><option value="">Auto resolve</option></select></label>' +
          '<button type="button" class="button emis-layout-pull" id="emis-set-' +
          ch +
          '-layout-pull" title="Copy position, size and style from the selected preset into overlays that have matching roles (no page reload).">Pull preset settings</button> ' +
          '<button type="button" class="button emis-layout-create" id="emis-set-' +
          ch +
          '-layout-create" title="Create missing caption/image overlays for each role in the selected preset (or Auto). Existing matching roles keep their text but get font/size/style from the zone.">Create elements for preset</button>' +
          '<label>When Auto <select id="emis-set-' +
          ch +
          '-layout-resolve"><option value="aspect_default">Default for aspect</option><option value="first">First for aspect</option></select></label>' +
          '<p class="description">Roles on overlays below take geometry from the preset when this is on. Selecting a preset or clicking Pull preset settings fills matching overlay fields. Fixed vs Adaptive is set on the preset (Smart Layout tab).</p></div>' +
          captionFields(ch)
      );
      $("emis-set-" + ch + "-strip").checked = block.strip_meta !== false;
      $("emis-set-" + ch + "-unify").checked = block.unify !== false;
      $("emis-set-" + ch + "-rename").checked = !!block.rename_file;
      if ($("emis-set-" + ch + "-create-new")) {
        var createFlat = view[ch + "_create_new_file"];
        var createVal = block.create_new_file != null ? block.create_new_file : createFlat;
        $("emis-set-" + ch + "-create-new").checked = !!createVal;
      }
      $("emis-set-" + ch + "-layout-enabled").checked = !!block.layout_enabled;
      $("emis-set-" + ch + "-layout-enabled").addEventListener("change", refreshAllRoleLocks);
      fillLayoutPresetSelect($("emis-set-" + ch + "-layout-preset"), block.layout_preset || "");
      (function (channel) {
        const presetSel = $("emis-set-" + channel + "-layout-preset");
        if (presetSel) {
          bindPresetApplyControls("emis-set-" + channel, presetSel);
        }
      })(ch);
      $("emis-set-" + ch + "-layout-resolve").value = block.layout_resolve === "first" ? "first" : "aspect_default";
      const textItems = textItemsFromBlock(block);
      const imageItems = imageItemsFromBlock(block);
      // Respect explicit false from saved Settings (do not force on from leftover items).
      if (block.caption === false) {
        $("emis-set-" + ch + "-caption").checked = false;
      } else if (block.caption === true) {
        $("emis-set-" + ch + "-caption").checked = true;
      } else {
        $("emis-set-" + ch + "-caption").checked =
          textItems.length > 0 && String(textItems[0].text || "").trim() !== "";
      }
      if (block.caption_image === false) {
        $("emis-set-" + ch + "-caption-image").checked = false;
      } else if (block.caption_image === true) {
        $("emis-set-" + ch + "-caption-image").checked = true;
      } else {
        $("emis-set-" + ch + "-caption-image").checked = imageItems.length > 0;
      }
      renderTextOverlays("emis-set-" + ch, textItems);
      renderImageOverlays("emis-set-" + ch, imageItems);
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
      $("emis-set-" + ch + "-caption-image").addEventListener("change", syncPipeline);
      bindOverlayLists(ch);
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

    // Collapse toggles for Unify options blocks (per channel).
    host.querySelectorAll("[data-unify-toggle]").forEach(function (btn) {
      const ch = btn.getAttribute("data-unify-toggle");
      const wrap = host.querySelector('[data-unify-collapse="' + ch + '"]');
      if (!wrap) return;
      const key = "unify_" + ch;
      const stored = collapseMap();
      if (stored[key]) {
        wrap.classList.add("is-collapsed");
        btn.setAttribute("aria-expanded", "false");
        const caret = btn.querySelector(".emis-unify-collapse__caret");
        if (caret) caret.textContent = "▸";
      }
      btn.addEventListener("click", function () {
        const closed = !wrap.classList.contains("is-collapsed");
        wrap.classList.toggle("is-collapsed", closed);
        btn.setAttribute("aria-expanded", closed ? "false" : "true");
        const caret = btn.querySelector(".emis-unify-collapse__caret");
        if (caret) caret.textContent = closed ? "▸" : "▾";
        const map = collapseMap();
        map[key] = closed;
        try {
          window.localStorage.setItem(COLLAPSE_KEY, JSON.stringify(map));
        } catch (e) {}
      });
    });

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
        '<button type="button" class="button" id="emis-font-upload">Upload font</button> ' +
        '<button type="button" class="button" id="emis-font-export" title="Download all custom fonts as JSON">Export fonts</button> ' +
        '<button type="button" class="button" id="emis-font-import" title="Import fonts from JSON export">Import fonts…</button>' +
        '<input type="file" id="emis-font-import-file" accept="application/json,.json" hidden />' +
        "</div>" +
        '<p class="description">Export packs TTF/OTF as base64 JSON for moving between sites. Import overwrites same filenames (or skip existing).</p>'
    );
    renderFontDirStatus();
    renderFontRows();
    on("emis-font-export", "click", function () {
      status("Exporting fonts…", "wait");
      request("fonts/export")
        .then(function (res) {
          var count = (res && res.count) || (res && res.fonts && res.fonts.length) || 0;
          if (!count) {
            status("No custom fonts to export", "err");
            return;
          }
          var stamp = new Date().toISOString().slice(0, 10);
          var payload = res;
          if (!res.format) {
            payload = {
              format: "easy-mcp-image-studio-fonts",
              version: 1,
              exported_at: new Date().toISOString(),
              fonts: res.fonts || [],
            };
          }
          var blob = new Blob([JSON.stringify(payload)], { type: "application/json;charset=utf-8" });
          var url = URL.createObjectURL(blob);
          var a = document.createElement("a");
          a.href = url;
          a.download = "emis-fonts-" + stamp + ".json";
          document.body.appendChild(a);
          a.click();
          setTimeout(function () {
            URL.revokeObjectURL(url);
            a.remove();
          }, 500);
          status("Exported " + count + " font(s)", "ok");
        })
        .catch(function (err) {
          status(err.message || "Font export failed", "err");
        });
    });
    on("emis-font-import", "click", function () {
      var inp = $("emis-font-import-file");
      if (inp) inp.click();
    });
    on("emis-font-import-file", "change", function () {
      var inp = $("emis-font-import-file");
      if (!inp || !inp.files || !inp.files[0]) return;
      var file = inp.files[0];
      inp.value = "";
      status("Reading " + file.name + "…", "wait");
      var reader = new FileReader();
      reader.onerror = function () {
        status("Could not read file", "err");
      };
      reader.onload = function () {
        var parsed;
        try {
          parsed = JSON.parse(String(reader.result || ""));
        } catch (e) {
          status("Invalid JSON file", "err");
          return;
        }
        var list = [];
        if (parsed && Array.isArray(parsed.fonts)) list = parsed.fonts;
        else if (Array.isArray(parsed)) list = parsed;
        if (!list.length) {
          status("No fonts in file", "err");
          return;
        }
        var mode = "merge";
        var choice = window.prompt(
          "Import " + list.length + " font(s).\n\nmerge = overwrite same filenames\nskip = keep existing filenames\n\nType: merge | skip",
          "merge"
        );
        if (choice === null) {
          status("Import cancelled", "ok");
          return;
        }
        choice = String(choice || "merge").toLowerCase().trim();
        if (choice === "skip" || choice === "merge") mode = choice;
        status("Importing fonts (" + mode + ")…", "wait");
        request("fonts/import", "POST", { mode: mode, fonts: list })
          .then(function (res) {
            applyFonts(res.fonts || [], res.fonts_dir);
            status(res.message || "Fonts imported", "ok");
          })
          .catch(function (err) {
            status(err.message || "Font import failed", "err");
          });
      };
      reader.readAsText(file);
    });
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
    const k = String(kind || "sans");
    if (k === "custom") return 'system-ui, -apple-system, "Segoe UI", Arial, Helvetica, sans-serif';
    if (k === "serif" || k.indexOf("serif") >= 0) return 'Georgia, "Times New Roman", Times, serif';
    if (k === "mono" || k.indexOf("mono") >= 0) return 'ui-monospace, SFMono-Regular, Menlo, Consolas, "Courier New", monospace';
    return 'system-ui, -apple-system, "Segoe UI", Arial, Helvetica, sans-serif';
  }

  function customFontFamily(filename) {
    const name = String(filename || "").replace(/^.*[\\/]/, "");
    if (!/^[a-zA-Z0-9._-]+\.(ttf|otf)$/i.test(name)) return "";
    const family = "EMIS-" + name.replace(/[^a-zA-Z0-9]+/g, "-");
    const id = "emis-ff-" + family;
    // Always (re)bind src when fonts_dir.url becomes available after catalog load.
    const base = String((fontsDir().url || "")).replace(/\/?$/, "/");
    const fallback = pluginUrl ? String(pluginUrl).replace(/\/?$/, "/") + "assets/fonts/" : "";
    const urlBase = base || fallback;
    if (!urlBase) return family;
    const fmt = /\.otf$/i.test(name) ? "opentype" : "truetype";
    // Path segment only — do not encode dots/underscores oddly for some servers.
    const url = urlBase + name.replace(/ /g, "%20");
    let style = document.getElementById(id);
    const css =
      '@font-face{font-family:"' +
      family +
      '";src:url("' +
      url +
      '") format("' +
      fmt +
      '");font-weight:100 900;font-style:normal italic;font-display:swap;}';
    if (!style) {
      style = document.createElement("style");
      style.id = id;
      style.setAttribute("data-emis-font", name);
      document.head.appendChild(style);
    }
    if (style.textContent !== css) {
      style.textContent = css;
    }
    return family;
  }

  /** Inject @font-face for every known custom font so layout canvas + textareas can use them. */
  function ensureCustomFontsLoaded() {
    fontNames().forEach(function (name) {
      customFontFamily(name);
    });
  }

  function styleCaptionTextarea(node, font, custom, bold, italic, underline) {
    if (!node) return;
    let family = stackForKind(font);
    if (font === "custom" && custom) {
      const loaded = customFontFamily(custom);
      if (loaded) family = '"' + loaded + '", ' + family;
    }
    node.style.fontFamily = family;
    node.style.fontWeight = bold ? "700" : "400";
    node.style.fontStyle = italic ? "italic" : "normal";
    node.style.textDecoration = underline ? "underline" : "none";
  }

  function previewCaptionChannel(ch) {
    const keys = ["emis-set-" + ch, channelToPagePrefix(ch)].filter(Boolean);
    keys.forEach(function (listKey) {
      const list = $(listKey + "-text-list");
      if (!list) return;
      list.querySelectorAll(".emis-overlay-card").forEach(function (card) {
        const ta = card.querySelector("[data-k=text]");
        const f = card.querySelector("[data-k=font]");
        const c = card.querySelector("[data-k=font_custom]");
        const b = card.querySelector("[data-k=bold]");
        const i = card.querySelector("[data-k=italic]");
        const u = card.querySelector("[data-k=underline]");
        styleCaptionTextarea(
          ta,
          f ? f.value : "sans",
          c ? c.value : "",
          !!(b && b.checked),
          !!(i && i.checked),
          !!(u && u.checked)
        );
      });
    });
  }

  function fontNames() {
    return (catalog && catalog.fonts) || [];
  }

  

  function getFullPresetById(presetId) {
    const id = String(presetId || "").trim();
    if (!id) return null;
    let found = null;
    (layoutPresetsFull || []).forEach(function (p) {
      if (p && String(p.id || "") === id) found = p;
    });
    if (found && Array.isArray(found.elements) && found.elements.length) return found;
    (layoutPresets || []).forEach(function (p) {
      if (p && String(p.id || "") === id) found = p;
    });
    return found;
  }

  /** Keep layoutPresetsFull in sync after save/fetch. */
  function upsertFullPreset(preset) {
    if (!preset || !preset.id) return;
    const id = String(preset.id);
    let hit = false;
    layoutPresetsFull = (layoutPresetsFull || []).map(function (p) {
      if (p && String(p.id || "") === id) {
        hit = true;
        return preset;
      }
      return p;
    });
    if (!hit) layoutPresetsFull = (layoutPresetsFull || []).concat([preset]);
    // Refresh catalog-style list entries used by selects
    let catHit = false;
    layoutPresets = (layoutPresets || []).map(function (p) {
      if (p && String(p.id || "") === id) {
        catHit = true;
        return {
          id: preset.id,
          name: preset.name,
          aspect: preset.aspect,
          kind: preset.kind,
          is_default_for_aspect: preset.is_default_for_aspect,
          is_global_default: preset.is_global_default,
          elements: preset.elements || [],
        };
      }
      return p;
    });
    if (!catHit) {
      layoutPresets = (layoutPresets || []).concat([
        {
          id: preset.id,
          name: preset.name,
          aspect: preset.aspect,
          kind: preset.kind,
          is_default_for_aspect: preset.is_default_for_aspect,
          is_global_default: preset.is_global_default,
          elements: preset.elements || [],
        },
      ]);
    }
  }

  /**
   * Always load the preset row from the server so Pull uses saved styles,
   * not a stale/catalog-only client copy.
   */
  function fetchPresetById(presetId) {
    const id = String(presetId || "").trim();
    if (!id) return Promise.resolve(null);
    return request("layout-presets?id=" + encodeURIComponent(id)).then(function (res) {
      const preset = res && res.preset ? res.preset : null;
      if (preset) upsertFullPreset(preset);
      return preset;
    });
  }

  function setCardField(card, key, value, opts) {
    if (!card || value === undefined) return;
    opts = opts || {};
    const silent = !!opts.silent;
    const el = card.querySelector("[data-k='" + key + "']");
    if (!el) return;
    if (el.type === "checkbox") {
      el.checked = !!value;
      if (!silent) {
        try { el.dispatchEvent(new Event("change", { bubbles: true })); } catch (e) {}
      }
      return;
    }
    // null → clear optional numeric fields (zone box etc.)
    if (value === null) {
      el.value = "";
      if (!silent) {
        try { el.dispatchEvent(new Event("input", { bubbles: true })); } catch (e) {}
      }
      return;
    }
    if (typeof value === "boolean") {
      el.value = value ? "1" : "";
      if (!silent) {
        try { el.dispatchEvent(new Event("change", { bubbles: true })); } catch (e) {}
      }
      return;
    }
    // Normalize v_align center → middle (backend + UI options)
    if (key === "v_align" && String(value) === "center") {
      el.value = "middle";
      if (!silent) {
        try { el.dispatchEvent(new Event("change", { bubbles: true })); } catch (e) {}
      }
      return;
    }
    el.value = String(value);
    if (!silent) {
      try {
        el.dispatchEvent(new Event("input", { bubbles: true }));
        el.dispatchEvent(new Event("change", { bubbles: true }));
      } catch (e) {}
    }
  }

  /** Zone active flag: omitted → true (same contract as LayoutApply on the server). */
  function isLayoutZoneActive(el) {
    if (!el || typeof el !== "object") return false;
    if (!Object.prototype.hasOwnProperty.call(el, "active")) return true;
    return !(el.active === false || el.active === 0 || el.active === "0" || el.active === "");
  }

  /**
   * Copy preset-owned geometry/style into overlay cards whose role matches a zone.
   * Does not touch content (text / url / media_id).
   * Inactive zones (active=false) are skipped — same as server LayoutApply.
   */
  function applyPresetSettingsToOverlays(listKey, presetId, opts) {
    opts = opts || {};
    let preset = opts.preset && typeof opts.preset === "object" ? opts.preset : null;
    if (!preset || !Array.isArray(preset.elements) || !preset.elements.length) {
      preset = getFullPresetById(presetId);
    }
    if (!preset || !Array.isArray(preset.elements) || !preset.elements.length) {
      if (opts.notify) status("No preset elements to apply.", "err");
      return false;
    }
    const textZones = {};
    const imageZones = {};
    preset.elements.forEach(function (el) {
      if (!el || !el.role) return;
      if (!isLayoutZoneActive(el)) return; // inactive zones: do not Pull styles
      const role = String(el.role || "").trim().toLowerCase();
      if (!role) return;
      const type = String(el.type || "text");
      if (type === "image" || type === "image_set") {
        if (!imageZones[role]) imageZones[role] = [];
        imageZones[role].push(el);
      } else {
        if (!textZones[role]) textZones[role] = [];
        textZones[role].push(el);
      }
    });

    let hits = 0;
    const textList = $(listKey + "-text-list");
    if (textList) {
      const roleCounts = {};
      textList.querySelectorAll(".emis-overlay-card").forEach(function (card) {
        const roleEl = card.querySelector("[data-k=role]");
        const role = roleEl ? String(roleEl.value || "").trim().toLowerCase() : "";
        if (!role || !textZones[role] || !textZones[role].length) return;
        const idx = roleCounts[role] || 0;
        roleCounts[role] = idx + 1;
        const zone = textZones[role][Math.min(idx, textZones[role].length - 1)];
        applyTextZoneToCard(card, zone, { full: true });
        hits++;
      });
    }
    const imageList = $(listKey + "-image-list");
    if (imageList) {
      const roleCounts = {};
      imageList.querySelectorAll(".emis-overlay-card").forEach(function (card) {
        const roleEl = card.querySelector("[data-k=role]");
        const role = roleEl ? String(roleEl.value || "").trim().toLowerCase() : "";
        if (!role || !imageZones[role] || !imageZones[role].length) return;
        const idx = roleCounts[role] || 0;
        roleCounts[role] = idx + 1;
        const zone = imageZones[role][Math.min(idx, imageZones[role].length - 1)];
        applyImageZoneToCard(card, zone, { full: true });
        hits++;
      });
    }
    refreshAllRoleLocks();
    if (opts.notify) {
      if (hits > 0) {
        status("Preset settings applied to " + hits + " overlay(s).", "ok");
      } else {
        status("No overlays with matching roles. Assign a role on an overlay first.", "err");
      }
    }
    return hits > 0;
  }

  /** Geometry + type metrics from preset (matches LayoutApply::merge_text_item). */
  var TEXT_ZONE_GEOMETRY_KEYS = [
    "mode", "left", "top", "box_w", "box_h",
    "float_pos", "float_x_min", "float_x_max", "float_y_min", "float_y_max",
    "font", "font_custom", "bold", "italic", "underline", "size", "color_alt", "adaptive_color",
    "max_chars", "max_lines", "text_direction", "text_overflow", "size_to_content",
    "h_align", "v_align", "letter_spacing", "line_height"
  ];
  /** Full style dump — only for explicit Pull, never on role change alone. */
  var TEXT_ZONE_STYLE_KEYS = [
    "color", "stroke", "stroke_color", "stroke_opacity", "stroke_alt", "stroke_color_alt", "stroke_opacity_alt", "opacity", "rotation",
    "shadow", "shadow_angle", "shadow_blur", "shadow_offset",
    "shadow_alt", "shadow_angle_alt", "shadow_blur_alt", "shadow_offset_alt",
    "bg", "bg_color", "bg_color_alt", "bg_opacity", "bg_padding", "bg_radius", "bg_rotation",
    "apply_rot_overlay"
  ];

  function applyTextZoneToCard(card, zone, opts) {
    if (!card || !zone) return;
    opts = opts || {};
    // full:true = geometry + style (role change and Pull). geometry-only if opts.full is false.
    const keys = opts.full
      ? TEXT_ZONE_GEOMETRY_KEYS.concat(TEXT_ZONE_STYLE_KEYS)
      : TEXT_ZONE_GEOMETRY_KEYS.slice();
    const silent = { silent: true };
    keys.forEach(function (k) {
      if (!Object.prototype.hasOwnProperty.call(zone, k)) return;
      setCardField(card, k, zone[k], silent);
    });
    // Always re-sync: hide custom file when zone uses a builtin font.
    bindFontCustomSync(card);
    syncFontCustomVisibility(card);
    applyRoleLock(card);
  }

  function applyImageZoneToCard(card, zone, opts) {
    if (!card || !zone) return;
    opts = opts || {};
    const silent = { silent: true };
    // Geometry always — never copy text rotation fields
    setCardField(card, "mode", zone.mode != null ? zone.mode : "relative", silent);
    if (zone.left != null) setCardField(card, "left", zone.left, silent);
    if (zone.top != null) setCardField(card, "top", zone.top, silent);
    const boxW = zone.box_w != null ? Number(zone.box_w) : 0;
    const boxH = zone.box_h != null ? Number(zone.box_h) : 0;
    if (boxW > 0 || boxH > 0) {
      setCardField(card, "size", "custom", silent);
      setCardField(card, "rel_width", boxW > 0 ? boxW : 0, silent);
      setCardField(card, "rel_height", boxH > 0 ? boxH : 0, silent);
      setCardField(card, "width", 0, silent);
      setCardField(card, "height", 0, silent);
    }
    // Floating position (same contract as free image overlays / text zones).
    if (Object.prototype.hasOwnProperty.call(zone, "float_pos")) {
      setCardField(card, "float_pos", !!zone.float_pos, silent);
    }
    ["float_x_min", "float_x_max", "float_y_min", "float_y_max"].forEach(function (k) {
      if (Object.prototype.hasOwnProperty.call(zone, k) && zone[k] !== undefined && zone[k] !== null) {
        setCardField(card, k, zone[k], silent);
      }
    });
    // Style (opacity, rotation, shadow…) only on explicit Pull so per-card edits stick
    if (opts.full) {
      const style = zone.item_style && typeof zone.item_style === "object" ? zone.item_style : {};
      ["opacity", "shape", "radius", "scale", "rotation", "shadow", "shadow_angle", "shadow_blur", "shadow_offset", "h_align", "v_align"].forEach(function (k) {
        if (Object.prototype.hasOwnProperty.call(style, k) && style[k] !== undefined && style[k] !== null) {
          setCardField(card, k, style[k], silent);
        }
      });
    }
    applyRoleLockImage(card);
  }

  function applyPresetForCardRole(card, listKey) {
    if (!card || !listKey) return;
    const sel = layoutPresetSelectForListKey(listKey);
    let presetId = sel ? String(sel.value || "").trim() : "";
    const roleEl = card.querySelector("[data-k=role]");
    const role = roleEl ? String(roleEl.value || "").trim().toLowerCase() : "";
    if (!role) return;
    const isImage = !!(card.querySelector("[data-k=url]") || card.querySelector("[data-k=media_id]"));
    // Auto resolve: use the preset that actually defines this role.
    if (!presetId) {
      presetId = findPresetIdForRole(role, isImage) || resolveAutoPresetId();
    }
    if (!presetId) return;
    const preset = getFullPresetById(presetId);
    if (!preset || !Array.isArray(preset.elements)) return;
    let zone = null;
    for (let i = 0; i < preset.elements.length; i++) {
      const el = preset.elements[i];
      if (!el || String(el.role || "").trim().toLowerCase() !== role) continue;
      if (!isLayoutZoneActive(el)) continue; // inactive zone must not style the card
      const t = String(el.type || "text");
      if (isImage && (t === "image" || t === "image_set")) {
        zone = el;
        break;
      }
      if (!isImage && t !== "image" && t !== "image_set") {
        zone = el;
        break;
      }
    }
    if (!zone) return;
    // Same as Pull: full zone style + geometry for this card only (not bulk overwrite).
    if (isImage) applyImageZoneToCard(card, zone, { full: true });
    else applyTextZoneToCard(card, zone, { full: true });
  }

  /**
   * Create overlay cards for preset roles that are not yet present on this listKey.
   * Existing matching roles keep text/content but receive font/size/style from the zone
   * (fixes reload → Create leaving one card on default sans while a new sibling got the preset font).
   * New cards get defaults + role + zone style.
   * Auto preset → resolveAutoPresetId() (global default → aspect default → first with elements).
   */
  function createMissingPresetElements(listKey, presetId, opts) {
    opts = opts || {};
    // Prefer the preset just fetched by the button (opts.preset) — catalog cache
    // may be thin / without elements and made Create look like a no-op.
    let preset = opts.preset && typeof opts.preset === "object" ? opts.preset : null;
    if (!preset || !Array.isArray(preset.elements) || !preset.elements.length) {
      preset = getFullPresetById(presetId);
    }
    if (!preset || !Array.isArray(preset.elements) || !preset.elements.length) {
      if (opts.notify) status("No preset elements to create from.", "err");
      return { text: 0, image: 0 };
    }

    const textZones = [];
    const imageZones = [];
    preset.elements.forEach(function (el) {
      if (!el || !el.role) return;
      if (!isLayoutZoneActive(el)) return; // inactive: do not Create / sync from this zone
      const role = String(el.role || "").trim().toLowerCase();
      if (!role) return;
      const type = String(el.type || "text");
      if (type === "image" || type === "image_set") {
        imageZones.push({ role: role, zone: el });
      } else {
        textZones.push({ role: role, zone: el });
      }
    });

    function countRoles(items) {
      const counts = {};
      (items || []).forEach(function (row) {
        const role = String((row && row.role) || "").trim().toLowerCase();
        if (!role) return;
        counts[role] = (counts[role] || 0) + 1;
      });
      return counts;
    }

    const textItems = readTextOverlays(listKey);
    const imageItems = readImageOverlays(listKey);
    const textHave = countRoles(textItems);
    const imageHave = countRoles(imageItems);

    // Track how many we still "owe" per role while walking preset zones in order.
    // Also mark which existing items already consumed a zone slot (1:1 with zone order).
    const textUsed = Object.assign({}, textHave);
    const imageUsed = Object.assign({}, imageHave);
    const textSynced = {};
    const imageSynced = {};

    let addedText = 0;
    let addedImage = 0;
    let syncedText = 0;
    let syncedImage = 0;

    function applyZoneKeys(item, zone, keys) {
      keys.forEach(function (k) {
        if (Object.prototype.hasOwnProperty.call(zone, k) && zone[k] !== undefined && zone[k] !== null) {
          item[k] = zone[k];
        }
      });
      // FontResolver only uses font_custom when font === "custom".
      if (item.font && item.font !== "custom") {
        item.font_custom = "";
      } else if (item.font === "custom" && zone && zone.font_custom) {
        item.font_custom = zone.font_custom;
      }
    }

    // Match next existing overlay with this role that has not been synced yet.
    function findNextRoleItem(items, role, syncedMap) {
      for (let i = 0; i < items.length; i++) {
        if (String((items[i] && items[i].role) || "").trim().toLowerCase() !== role) continue;
        if (syncedMap[i]) continue;
        return i;
      }
      return -1;
    }

    textZones.forEach(function (entry) {
      const role = entry.role;
      const have = textUsed[role] || 0;
      if (have > 0) {
        textUsed[role] = have - 1;
        // Existing role was previously left alone → font/style stayed at defaults after reload.
        // Sync geometry + typography + style from the zone; keep the user's text content.
        const idx = findNextRoleItem(textItems, role, textSynced);
        if (idx >= 0) {
          applyZoneKeys(textItems[idx], entry.zone, TEXT_ZONE_GEOMETRY_KEYS.concat(TEXT_ZONE_STYLE_KEYS));
          textSynced[idx] = true;
          syncedText++;
        }
        return;
      }
      if (textItems.length >= 8) return;
      const item = textOverlayDefaults();
      item.role = role;
      // Seed geometry/style from the zone so the new card matches the preset.
      applyZoneKeys(item, entry.zone, TEXT_ZONE_GEOMETRY_KEYS.concat(TEXT_ZONE_STYLE_KEYS));
      if (entry.zone.placeholder && !item.text) {
        item.text = String(entry.zone.placeholder);
      } else if (entry.zone.label && !item.text) {
        item.text = String(entry.zone.label);
      }
      textItems.push(item);
      addedText++;
    });

    imageZones.forEach(function (entry) {
      const role = entry.role;
      const have = imageUsed[role] || 0;
      const imgKeys = [
        "mode", "left", "top", "width", "height", "rel_width", "rel_height",
        "size", "shape", "radius", "scale", "fit_x", "fit_y", "opacity", "rotation",
        "shadow", "shadow_angle", "shadow_blur", "shadow_offset", "h_align", "v_align",
        "float_pos", "float_x_min", "float_x_max", "float_y_min", "float_y_max"
      ];
      if (have > 0) {
        imageUsed[role] = have - 1;
        const idx = findNextRoleItem(imageItems, role, imageSynced);
        if (idx >= 0) {
          applyZoneKeys(imageItems[idx], entry.zone, imgKeys);
          // item_style from zone when present
          if (entry.zone.item_style && typeof entry.zone.item_style === "object") {
            applyZoneKeys(imageItems[idx], entry.zone.item_style, imgKeys);
          }
          imageSynced[idx] = true;
          syncedImage++;
        }
        return;
      }
      if (imageItems.length >= 8) return;
      const item = imageOverlayDefaults();
      item.role = role;
      applyZoneKeys(item, entry.zone, imgKeys);
      if (entry.zone.item_style && typeof entry.zone.item_style === "object") {
        applyZoneKeys(item, entry.zone.item_style, imgKeys);
      }
      imageItems.push(item);
      addedImage++;
    });

    if (addedText === 0 && addedImage === 0 && syncedText === 0 && syncedImage === 0) {
      if (opts.notify) {
        status("All preset roles already have overlays. Nothing to create.", "ok");
      }
      return { text: 0, image: 0 };
    }

    // Turn on overlay toggles so new items are included in requests.
    const cap = $(listKey + "-caption");
    const capImg = $(listKey + "-caption-image");
    if ((addedText > 0 || syncedText > 0) && cap) cap.checked = true;
    if ((addedImage > 0 || syncedImage > 0) && capImg) capImg.checked = true;

    // Always re-render when we synced existing cards so font/style show up in the UI.
    if (addedText > 0 || syncedText > 0) {
      renderTextOverlays(listKey, textItems, { expandIndex: textItems.length - 1 });
    }
    if (addedImage > 0 || syncedImage > 0) {
      renderImageOverlays(listKey, imageItems, { expandIndex: imageItems.length - 1 });
    }

    // Re-bind add/remove handlers for this listKey (page or settings).
    if (listKey.indexOf("emis-set-") === 0) {
      const ch = listKey.replace(/^emis-set-/, "");
      bindOverlayLists(ch);
      // Reveal caption/image field blocks (is-off + disabled inputs).
      if (typeof syncPipeline === "function") syncPipeline();
      else if (typeof previewCaptionChannel === "function") previewCaptionChannel(ch);
    } else {
      bindPageOverlayLists(listKey);
      if (typeof setPageOverlayEnabled === "function") setPageOverlayEnabled(listKey);
      const ch = pagePrefixToChannel(listKey);
      if (ch && typeof previewCaptionChannel === "function") previewCaptionChannel(ch);
    }

    refreshRoleOptionsForListKey(listKey);
    refreshAllRoleLocks();

    if (opts.notify) {
      const bits = [];
      if (addedText) bits.push("created " + addedText + " text");
      if (addedImage) bits.push("created " + addedImage + " image");
      if (syncedText) bits.push("synced style on " + syncedText + " text");
      if (syncedImage) bits.push("synced style on " + syncedImage + " image");
      status(bits.length ? bits.join("; ") + "." : "Nothing to create.", "ok");
    }
    return { text: addedText, image: addedImage, syncedText: syncedText, syncedImage: syncedImage };
  }

  function bindPresetApplyControls(listKey, presetSel) {

    if (!presetSel) return;
    if (!presetSel._emisRoleBound) {
      presetSel._emisRoleBound = true;
      presetSel.addEventListener("change", function () {
        // Only refresh role options / locks — do NOT overwrite overlay styles.
        // Explicit "Pull preset settings" copies geometry & style from the server.
        refreshRoleOptionsForListKey(listKey);
        refreshAllRoleLocks();
      });
    }
    // Ensure a "Pull preset settings" button sits next to the select
    let btn = document.getElementById(listKey + "-layout-pull");
    if (!btn) {
      const label = presetSel.closest("label") || presetSel.parentElement;
      btn = document.createElement("button");
      btn.type = "button";
      btn.className = "button emis-layout-pull";
      btn.id = listKey + "-layout-pull";
      btn.textContent = "Pull preset settings";
      btn.title = "Fetch the latest preset from the server and copy position, size and style into overlays with matching roles (same type only).";
      if (label && label.parentNode) {
        label.parentNode.insertBefore(btn, label.nextSibling);
      } else if (presetSel.parentNode) {
        presetSel.parentNode.appendChild(btn);
      }
    }
    if (!btn._emisPullBound) {
      btn._emisPullBound = true;
      btn.addEventListener("click", function () {
        let pid = String(presetSel.value || "").trim();
        if (!pid) {
          pid = resolveAutoPresetId();
          if (!pid) {
            status("No layout presets found. Create one under Smart Layout, or pick a preset instead of Auto.", "err");
            return;
          }
          status("Auto resolve → using preset «" + pid + "»…", "wait");
        } else {
          status("Loading preset…", "wait");
        }
        fetchPresetById(pid)
          .then(function (preset) {
            if (!preset || !Array.isArray(preset.elements) || !preset.elements.length) {
              status("Preset has no zones to apply.", "err");
              return;
            }
            applyPresetSettingsToOverlays(listKey, pid, { notify: true, preset: preset });
          })
          .catch(function (err) {
            status((err && err.message) || "Failed to load preset", "err");
          });
      });
    }

    // "Create elements for preset" — add missing role overlays on the client
    let createBtn = document.getElementById(listKey + "-layout-create");
    if (!createBtn) {
      const pullBtn = document.getElementById(listKey + "-layout-pull");
      createBtn = document.createElement("button");
      createBtn.type = "button";
      createBtn.className = "button emis-layout-create";
      createBtn.id = listKey + "-layout-create";
      createBtn.textContent = "Create elements for preset";
      createBtn.title =
        "Create missing caption/image overlays for each role in the selected preset (or Auto). Existing matching roles keep their text but get font/size/style from the zone.";
      if (pullBtn && pullBtn.parentNode) {
        pullBtn.parentNode.insertBefore(createBtn, pullBtn.nextSibling);
      } else if (presetSel.parentNode) {
        presetSel.parentNode.appendChild(createBtn);
      }
    }
    if (!createBtn._emisCreateBound) {
      createBtn._emisCreateBound = true;
      createBtn.addEventListener("click", function () {
        let pid = String(presetSel.value || "").trim();
        if (!pid) {
          pid = resolveAutoPresetId();
          if (!pid) {
            status("No layout presets found. Create one under Smart Layout, or pick a preset instead of Auto.", "err");
            return;
          }
          status("Auto resolve → using preset «" + pid + "»…", "wait");
        } else {
          status("Loading preset…", "wait");
        }
        fetchPresetById(pid)
          .then(function (preset) {
            if (!preset || !Array.isArray(preset.elements) || !preset.elements.length) {
              status("Preset has no zones to create from.", "err");
              return;
            }
            createMissingPresetElements(listKey, pid, { notify: true, preset: preset });
          })
          .catch(function (err) {
            status((err && err.message) || "Failed to load preset", "err");
          });
      });
    }
  }

    /** Built-in role labels from catalog (id → label). */

  /** Luma 0–1 from #rgb / #rrggbb */
  function parseHexRgb(hex) {
    hex = String(hex || "#ffffff").replace("#", "").trim();
    if (hex.length === 3) hex = hex[0] + hex[0] + hex[1] + hex[1] + hex[2] + hex[2];
    if (hex.length < 6) return { r: 255, g: 255, b: 255 };
    return {
      r: parseInt(hex.slice(0, 2), 16) || 0,
      g: parseInt(hex.slice(2, 4), 16) || 0,
      b: parseInt(hex.slice(4, 6), 16) || 0,
    };
  }
  function rgbToHex(r, g, b) {
    function h(n) {
      n = Math.max(0, Math.min(255, Math.round(n)));
      var s = n.toString(16);
      return s.length < 2 ? "0" + s : s;
    }
    return ("#" + h(r) + h(g) + h(b)).toUpperCase();
  }
  function hexLuma(hex) {
    var c = parseHexRgb(hex);
    return (0.2126 * c.r + 0.7152 * c.g + 0.0722 * c.b) / 255;
  }
  /** Invert primary so each palette change visibly updates alternate. */
  function suggestAltFill(primary) {
    var c = parseHexRgb(primary);
    var ir = 255 - c.r, ig = 255 - c.g, ib = 255 - c.b;
    var yPri = (0.2126 * c.r + 0.7152 * c.g + 0.0722 * c.b) / 255;
    var yAlt = (0.2126 * ir + 0.7152 * ig + 0.0722 * ib) / 255;
    var hi = Math.max(yPri, yAlt), lo = Math.min(yPri, yAlt);
    if ((hi + 0.05) / (lo + 0.05) < 2.6) {
      return yPri >= 0.5 ? "#1A1512" : "#FFF8F0";
    }
    return rgbToHex(ir, ig, ib);
  }
  function contrastRatioHex(a, b) {
    var l1 = hexLuma(a), l2 = hexLuma(b);
    var hi = Math.max(l1, l2), lo = Math.min(l1, l2);
    return (hi + 0.05) / (lo + 0.05);
  }
  /**
   * Plate alternate depends on TWO inputs: primary plate + text color for that pair.
   * Must stay readable under color_alt (not black-on-black).
   */
  function suggestAltBg(bgPrimary, textForPair) {
    var text = textForPair || "#ffffff";
    var yText = hexLuma(text);
    var c = parseHexRgb(bgPrimary || "#000000");
    var inv = rgbToHex(255 - c.r, 255 - c.g, 255 - c.b);
    // Prefer inverted plate when it contrasts with the text it will sit under.
    if (contrastRatioHex(inv, text) >= 2.8) {
      return inv;
    }
    // Pole opposite to text (light text → dark plate).
    var pole = yText >= 0.5 ? "#1A1512" : "#FFF8F0";
    if (contrastRatioHex(pole, text) < 2.8) {
      pole = yText >= 0.5 ? "#000000" : "#FFFFFF";
    }
    return pole;
  }
  function flashColorInput(node) {
    if (!node) return;
    // Visual only — never focus the control (avoids jumping to JSON / tables).
    node.classList.remove("emis-alt-flash");
    void node.offsetWidth;
    node.classList.add("emis-alt-flash");
    setTimeout(function () {
      try { node.classList.remove("emis-alt-flash"); } catch (e) {}
    }, 600);
  }
  function restoreFocusAndScroll(prevEl, sx, sy) {
    try {
      if (prevEl && prevEl.focus) {
        if (typeof prevEl.focus === "function") {
          try {
            prevEl.focus({ preventScroll: true });
          } catch (e1) {
            prevEl.focus();
          }
        }
      }
    } catch (e2) {}
    try {
      window.scrollTo(sx, sy);
    } catch (e3) {}
  }
  /** Apply alt colors on one overlay card from its primary inputs. */
  function applyCardAltColors(card) {
    if (!card) return;
    var fill = card.querySelector('[data-k="color"]');
    var fillAlt = card.querySelector('[data-k="color_alt"]');
    var bg = card.querySelector('[data-k="bg_color"]');
    var bgAlt = card.querySelector('[data-k="bg_color_alt"]');
    var stroke = card.querySelector('[data-k="stroke_color"]');
    var strokeAlt = card.querySelector('[data-k="stroke_color_alt"]');
    var textAlt = fill ? suggestAltFill(fill.value || "#ffffff") : "#1A1512";
    if (fillAlt) fillAlt.value = textAlt;
    if (bg && bgAlt) {
      bgAlt.value = suggestAltBg(bg.value || "#000000", textAlt);
    }
    // Outline alt color follows same contrast heuristic as fill.
    if (stroke && strokeAlt) {
      strokeAlt.value = suggestAltFill(stroke.value || "#000000");
    }
    // Shadow alts: if empty, seed from primary so adaptive has a pair to switch to.
    var shadowKeys = [
      ["shadow", "shadow_alt"],
      ["shadow_angle", "shadow_angle_alt"],
      ["shadow_blur", "shadow_blur_alt"],
      ["shadow_offset", "shadow_offset_alt"],
      ["stroke", "stroke_alt"]
    ];
    shadowKeys.forEach(function (pair) {
      var prim = card.querySelector('[data-k="' + pair[0] + '"]');
      var alt = card.querySelector('[data-k="' + pair[1] + '"]');
      if (!prim || !alt) return;
      if (alt.value === "" || alt.value == null) {
        alt.value = prim.value;
      }
    });
  }

  /**
   * Client-only auto-pick / recalc via event delegation on the list
   * (works even after re-render; type=color fires input+change in all browsers).
   */
  function bindAutoAltColorsOnList(list) {
    if (!list || list._emisAutoAltDel) return;
    list._emisAutoAltDel = true;
    // User edited an alternate field → keep it on next save (not a suggested placeholder).
    list.addEventListener("input", function (e) {
      var t = e.target;
      if (!t || !t.getAttribute) return;
      var k = t.getAttribute("data-k") || "";
      if (k === "color_alt" || k === "bg_color_alt" || k === "stroke_color_alt" || k.indexOf("_alt") > 0) {
        t.setAttribute("data-emis-had-alt", "1");
      }
    }, true);
    function onPrimary(e) {
      var t = e.target;
      if (!t || !t.getAttribute) return;
      var k = t.getAttribute("data-k");
      if (k !== "color" && k !== "bg_color" && k !== "stroke_color" && k !== "stroke" && k !== "shadow" && k !== "shadow_angle" && k !== "shadow_blur" && k !== "shadow_offset") return;
      var card = t.closest(".emis-overlay-card");
      if (!card) return;
      var auto = card.querySelector('[data-k="auto_alt_colors"]');
      if (!auto || !auto.checked) return;
      applyCardAltColors(card);
    }
    list.addEventListener("input", onPrimary, true);
    list.addEventListener("change", onPrimary, true);
    list.addEventListener(
      "click",
      function (e) {
        var btn = e.target && e.target.closest ? e.target.closest("[data-recalc-alt]") : null;
        if (!btn) return;
        e.preventDefault();
        e.stopPropagation();
        var card = btn.closest(".emis-overlay-card");
        if (!card) return;
        applyCardAltColors(card);
      },
      true
    );
  }

  /** @deprecated kept name for call sites — now ensures list delegation */
  function bindAutoAltColors(card) {
    if (!card) return;
    var list = card.parentElement;
    if (list) bindAutoAltColorsOnList(list);
  }

  function layoutRoleLabelMap() {
    const map = {};
    const roles =
      (catalog && catalog.layouts && catalog.layouts.roles) ||
      [
        { id: "title", label: "Title" },
        { id: "subtitle", label: "Subtitle" },
        { id: "time", label: "Time" },
        { id: "cta", label: "CTA" },
        { id: "badge", label: "Badge" },
        { id: "ingredient", label: "Ingredient" },
        { id: "ingredients", label: "Ingredients (set)" },
        { id: "hero", label: "Hero image" },
      ];
    roles.forEach(function (r) {
      const id = r.id || r;
      if (id) map[id] = r.label || id;
    });
    return map;
  }

  /** Roles used by a preset (unique per role+type). */
  function rolesFromPresetId(presetId) {
    const id = String(presetId || "").trim();
    if (!id) return [];
    let preset = getFullPresetById(id);
    if (!preset || !Array.isArray(preset.elements)) return [];
    const seen = {};
    const out = [];
    preset.elements.forEach(function (el) {
      if (!el || typeof el !== "object") return;
      const role = String(el.role || "").trim().toLowerCase();
      if (!role) return;
      const type = String(el.type || "text");
      const key = role + "::" + type;
      if (seen[key]) return;
      seen[key] = true;
      out.push({ id: role, type: type, label: el.label || "" });
    });
    return out;
  }

  /** Filter preset roles by overlay kind: text | image (image includes image_set). */
  function filterRolesByKind(roles, kind) {
    const list = Array.isArray(roles) ? roles : [];
    if (!kind) return list.slice();
    return list.filter(function (r) {
      const t = typeof r === "object" ? String(r.type || "text") : "text";
      if (kind === "text") return t !== "image" && t !== "image_set";
      if (kind === "image") return t === "image" || t === "image_set";
      return true;
    });
  }

  /**
   * Resolve which layout-preset <select> belongs to an overlay listKey
   * (emis-set-pick | emis-pick | emis-gen | emis-lib …).
   */
  function layoutPresetSelectForListKey(listKey) {
    const key = String(listKey || "");
    if (key.indexOf("emis-set-") === 0) {
      return $(key + "-layout-preset");
    }
    // Page tabs: emis-pick / emis-gen / emis-lib
    if (key === "emis-pick" || key === "emis-gen" || key === "emis-lib") {
      return $(key + "-layout-preset");
    }
    // Fallback: look near the list for a preset select
    const list = $(key + "-text-list") || $(key + "-image-list") || $(key);
    if (list) {
      const box = list.closest(".emis-pipe-run") || list.closest(".emis-group") || list.parentElement;
      if (box && box.querySelector) {
        return box.querySelector('select[id$="-layout-preset"]');
      }
    }
    return null;
  }

  /** Union of roles from every loaded preset (for Auto resolve). */
  function rolesFromAllPresets() {
    const seen = {};
    const out = [];
    const sources = [];
    if (layoutPresetsFull && layoutPresetsFull.length) sources.push(layoutPresetsFull);
    if (layoutPresets && layoutPresets.length) sources.push(layoutPresets);
    sources.forEach(function (arr) {
      (arr || []).forEach(function (p) {
        if (!p || !Array.isArray(p.elements)) return;
        p.elements.forEach(function (el) {
          if (!el || typeof el !== "object") return;
          const role = String(el.role || "").trim().toLowerCase();
          if (!role) return;
          const type = String(el.type || "text");
          const key = role + "::" + type;
          if (seen[key]) return;
          seen[key] = true;
          out.push({ id: role, type: type, label: el.label || "" });
        });
      });
    });
    return out;
  }

  /** Built-in catalog roles with type hints when no presets define any. */
  function catalogRolesFallback(kind) {
    const builtins = [
      { id: "title", type: "text", label: "Title" },
      { id: "subtitle", type: "text", label: "Subtitle" },
      { id: "time", type: "text", label: "Time" },
      { id: "cta", type: "text", label: "CTA" },
      { id: "badge", type: "text", label: "Badge" },
      { id: "ingredient", type: "image", label: "Ingredient" },
      { id: "ingredients", type: "image_set", label: "Ingredients (set)" },
      { id: "hero", type: "image", label: "Hero image" },
    ];
    return filterRolesByKind(builtins, kind || "");
  }

  /**
   * Prefer explicit preset; Auto resolve → all roles from every preset;
   * still empty → catalog builtins so a role can always be assigned.
   */
  function allowedRolesForListKey(listKey, kind) {
    const sel = layoutPresetSelectForListKey(listKey);
    const presetId = sel ? String(sel.value || "").trim() : "";
    const k = kind || "";
    if (presetId) {
      return filterRolesByKind(rolesFromPresetId(presetId), k);
    }
    // Auto resolve: roles from all presets (server will bind the aspect-matched one).
    let all = filterRolesByKind(rolesFromAllPresets(), k);
    if (all.length) return all;
    return catalogRolesFallback(k);
  }

  /** When Auto, pick a concrete preset id for Pull / role apply (default → first with zones). */
  function resolveAutoPresetId() {
    const full = layoutPresetsFull && layoutPresetsFull.length ? layoutPresetsFull : layoutPresets || [];
    let hit = null;
    for (let i = 0; i < full.length; i++) {
      if (full[i] && full[i].is_global_default) {
        hit = full[i];
        break;
      }
    }
    if (!hit) {
      for (let i = 0; i < full.length; i++) {
        if (full[i] && full[i].is_default_for_aspect) {
          hit = full[i];
          break;
        }
      }
    }
    if (!hit) {
      for (let i = 0; i < full.length; i++) {
        if (full[i] && Array.isArray(full[i].elements) && full[i].elements.length) {
          hit = full[i];
          break;
        }
      }
    }
    return hit && hit.id ? String(hit.id) : "";
  }

  /** Find any loaded preset that has this role (+ type) — used when channel preset is Auto. */
  function findPresetIdForRole(role, isImage) {
    const r = String(role || "").trim().toLowerCase();
    if (!r) return "";
    const full = layoutPresetsFull && layoutPresetsFull.length ? layoutPresetsFull : layoutPresets || [];
    for (let i = 0; i < full.length; i++) {
      const p = full[i];
      if (!p || !Array.isArray(p.elements)) continue;
      for (let j = 0; j < p.elements.length; j++) {
        const el = p.elements[j];
        if (!el) continue;
        if (String(el.role || "").trim().toLowerCase() !== r) continue;
        const t = String(el.type || "text");
        const img = t === "image" || t === "image_set";
        if (isImage ? img : !img) return String(p.id || "");
      }
    }
    return "";
  }

  /**
   * Role dropdown: roles from selected preset, or (Auto) all presets / catalog.
   * Current value is always kept even if not in the list.
   */
  function layoutRoleOptionsHtml(selected, allowedRoles) {
    const labels = layoutRoleLabelMap();
    const cur = String(selected || "");
    let html = '<option value="">— none (free) —</option>';
    const seen = {};
    const list = Array.isArray(allowedRoles) ? allowedRoles : null;
    if (list && list.length) {
      list.forEach(function (r) {
        const id = typeof r === "string" ? r : r.id || r;
        if (!id || seen[id]) return;
        seen[id] = true;
        const label = (typeof r === "object" && r.label) || labels[id] || id;
        const typeHint = typeof r === "object" && r.type ? " · " + r.type : "";
        html +=
          '<option value="' +
          id +
          '"' +
          (cur === id ? " selected" : "") +
          ">" +
          label +
          " (" +
          id +
          ")" +
          typeHint +
          "</option>";
      });
    }
    if (cur && !seen[cur]) {
      html +=
        '<option value="' +
        cur +
        '" selected>' +
        (labels[cur] || cur) +
        " (" +
        cur +
        ") — not in preset</option>";
    }
    return html;
  }

  /** Rebuild role <select> options on all overlay cards under listKey. */
  function refreshRoleOptionsForListKey(listKey) {
    const textAllowed = allowedRolesForListKey(listKey, "text");
    const imageAllowed = allowedRolesForListKey(listKey, "image");
    [
      { suf: "-text-list", allowed: textAllowed, kind: "text" },
      { suf: "-image-list", allowed: imageAllowed, kind: "image" },
    ].forEach(function (spec) {
      const list = $(listKey + spec.suf);
      if (!list) return;
      list.querySelectorAll(".emis-overlay-card [data-k=role]").forEach(function (sel) {
        const cur = sel.value || "";
        // Drop cross-type roles (image role on text card and vice versa)
        let next = cur;
        const ok = spec.allowed.some(function (r) {
          const id = typeof r === "string" ? r : r.id;
          return id === cur;
        });
        if (cur && !ok) next = "";
        sel.innerHTML = layoutRoleOptionsHtml(next, spec.allowed);
        sel.value = next;
      });
    });
  }

  function refreshAllRoleOptions() {
    ["emis-set-pick", "emis-set-generate", "emis-set-library", "emis-pick", "emis-gen", "emis-lib"].forEach(
      function (listKey) {
        refreshRoleOptionsForListKey(listKey);
      }
    );
  }

  function layoutEnabledNear(card) {
    if (!card) return false;
    let box = card.closest(".emis-pipe-run") || card.closest(".emis-group");
    if (box) {
      const en = box.querySelector('input[id$="-layout-enabled"]');
      if (en) return !!en.checked;
    }
    let node = card.parentElement;
    while (node && node !== document.body) {
      const en = node.querySelector && node.querySelector('input[id$="-layout-enabled"]');
      if (en) return !!en.checked;
      node = node.parentElement;
    }
    return false;
  }

  function refreshAllRoleLocks() {
    document.querySelectorAll(".emis-overlay-card").forEach(function (card) {
      if (card.querySelector("[data-k=url]") || card.querySelector("[data-k=media_id]")) {
        applyRoleLockImage(card);
      } else {
        applyRoleLock(card);
      }
    });
  }


  function applyRoleLockImage(card) {
    if (!card) return;
    const roleEl = card.querySelector("[data-k=role]");
    const role = roleEl ? String(roleEl.value || "").trim() : "";
    const locked = role !== "" && layoutEnabledNear(card);
    // Geometry only — style (opacity, shadow, shape…) stays editable.
    ["mode", "left", "top", "size", "width", "height", "rel_width", "rel_height"].forEach(function (k) {
      const el = card.querySelector("[data-k=" + k + "]");
      if (!el) return;
      el.disabled = locked;
      const wrap = el.closest("label") || el.closest(".emis-range") || el;
      if (wrap && wrap.classList) wrap.classList.toggle("is-role-locked", locked);
    });
    let hint = card.querySelector(".emis-role-lock-hint");
    if (locked) {
      if (!hint) {
        hint = document.createElement("p");
        hint.className = "description emis-role-lock-hint";
        const body = card.querySelector(".emis-overlay-card__body");
        if (body) body.insertBefore(hint, body.firstChild);
      }
      hint.textContent =
        "Role «" + role + "»: zone position/size from Smart Layout preset (style still editable).";
    } else if (hint) {
      hint.remove();
    }
  }

  function applyRoleLock(card) {
    if (!card) return;
    const roleEl = card.querySelector("[data-k=role]");
    const role = roleEl ? String(roleEl.value || "").trim() : "";
    const locked = role !== "" && layoutEnabledNear(card);
    // Only lock geometry / type size that Smart Layout owns (user can still edit color, bg, shadow, align…).
    const keys = [
      "mode", "left", "top", "size", "font", "font_custom",
      "box_w", "box_h", "size_to_content", "text_overflow", "max_chars", "max_lines", "text_direction"
    ];
    keys.forEach(function (k) {
      const el = card.querySelector("[data-k=" + k + "]");
      if (!el) return;
      el.disabled = locked;
      const wrap = el.closest("label") || el.closest(".emis-range") || el;
      if (wrap && wrap.classList) wrap.classList.toggle("is-role-locked", locked);
    });
    let hint = card.querySelector(".emis-role-lock-hint");
    if (locked) {
      if (!hint) {
        hint = document.createElement("p");
        hint.className = "description emis-role-lock-hint";
        const body = card.querySelector(".emis-overlay-card__body");
        if (body) body.insertBefore(hint, body.firstChild);
      }
      hint.textContent =
        "Role «" + role + "»: zone position/size/font from Smart Layout preset (style still editable).";
    } else if (hint) {
      hint.remove();
    }
  }

  /**
   * Font key "custom" is the only mode that uses font_custom (matches FontResolver).
   * MCP always sends both explicitly; the admin UI used to leave Custom file visible
   * for builtins so picking a TTF did nothing until font was also set to custom.
   */
  function syncFontCustomVisibility(scope) {
    const roots = [];
    if (scope && scope.classList && scope.classList.contains("emis-overlay-card")) {
      roots.push(scope);
    } else if (scope && scope.querySelectorAll) {
      scope.querySelectorAll(".emis-overlay-card").forEach(function (c) {
        roots.push(c);
      });
    }
    roots.forEach(function (card) {
      const fontEl = card.querySelector('[data-k="font"]');
      const row = card.querySelector(".emis-font-custom-row");
      if (!fontEl || !row) return;
      row.style.display = String(fontEl.value || "") === "custom" ? "" : "none";
    });
    const lzFont = $("emis-lz-font");
    const lzCustom = $("emis-lz-font-custom");
    const lzRow =
      $("emis-lz-font-custom-row") ||
      (lzCustom && lzCustom.closest ? lzCustom.closest("label") : null);
    if (lzFont && lzRow) {
      lzRow.style.display = String(lzFont.value || "") === "custom" ? "" : "none";
    }
  }

  function bindFontCustomSync(card) {
    if (!card || card._emisFontSyncBound) return;
    card._emisFontSyncBound = true;
    const fontEl = card.querySelector('[data-k="font"]');
    const customEl = card.querySelector('[data-k="font_custom"]');
    if (fontEl) {
      fontEl.addEventListener("change", function () {
        if (String(fontEl.value || "") !== "custom" && customEl) {
          customEl.value = "";
        }
        syncFontCustomVisibility(card);
        previewCaptionChannelFromCard(card);
      });
    }
    if (customEl) {
      customEl.addEventListener("change", function () {
        if (customEl.value && fontEl && String(fontEl.value || "") !== "custom") {
          fontEl.value = "custom";
        }
        syncFontCustomVisibility(card);
        previewCaptionChannelFromCard(card);
      });
    }
    syncFontCustomVisibility(card);
  }

  function previewCaptionChannelFromCard(card) {
    if (!card) return;
    const list = card.closest("[id$='-text-list']");
    if (!list || !list.id) return;
    const m = String(list.id).match(/^(.+)-text-list$/);
    if (!m) return;
    const listKey = m[1];
    const ch =
      listKey.indexOf("pick") >= 0
        ? "pick"
        : listKey.indexOf("generate") >= 0
          ? "generate"
          : listKey.indexOf("library") >= 0
            ? "library"
            : "";
    if (ch) previewCaptionChannel(ch);
  }

  function fontSelectOptionsHtml() {
    const builtins =
      (catalog && catalog.font_builtins) ||
      [
        { id: "sans", label: "Sans (default)" },
        { id: "serif", label: "Serif (default)" },
        { id: "mono", label: "Mono (default)" },
      ];
    let html = "";
    builtins.forEach(function (b) {
      const id = b.id || b;
      const label = b.label || id;
      const mark = b.available === false ? " (not on host)" : "";
      html += '<option value="' + id + '">' + label + mark + "</option>";
    });
    html += '<option value="custom">custom file</option>';
    return html;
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
    ensureCustomFontsLoaded();
    ["pick", "generate", "library"].forEach(function (ch) {
      ["emis-set-" + ch, channelToPagePrefix(ch)].filter(Boolean).forEach(function (listKey) {
        const list = $(listKey + "-text-list");
        if (!list) return;
        list.querySelectorAll("[data-k=font_custom]").forEach(function (sel) {
          fillFontSelect(sel, sel.value);
        });
      });
      previewCaptionChannel(ch);
    });
    // Layout form custom select + canvas preview.
    if ($("emis-lz-font-custom")) {
      fillFontSelect($("emis-lz-font-custom"), $("emis-lz-font-custom").value);
    }
    syncFontCustomVisibility(document);
    if (typeof renderLayoutCanvas === "function") {
      try { renderLayoutCanvas(); } catch (e) {}
    }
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
    ensureCustomFontsLoaded();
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
    if (data.layouts && Array.isArray(data.layouts.presets)) {
      layoutPresets = data.layouts.presets;
    }
    applyPageLayoutFromSettings();
    loadLayoutPresets();

    restoreLast(data.last);
    busy("emis-gen-sizes", false);
    if ($("emis-history")) {
      loadHistory().catch(function (err) {
        status(err.message, "err");
      });
    }
    status("");
  }

  function fillLayoutPresetSelect(node, current) {
    if (!node) return;
    const cur = current || node.value || "";
    let html = '<option value="">Auto resolve</option>';
    const list = layoutPresets || [];
    if (!list.length) {
      // Keep only Auto; title explains why the list is empty.
      node.title = "No saved presets yet. Create one under Smart Layout → Presets. Roles still work in Auto (from catalog / all presets once saved).";
    } else {
      node.title = "Auto resolve picks the default preset for the image aspect. Or choose a preset explicitly.";
      list.forEach(function (p) {
        html +=
          '<option value="' +
          (p.id || "") +
          '">' +
          (p.name || p.id) +
          " (" +
          (p.aspect || "*") +
          ")</option>";
      });
    }
    node.innerHTML = html;
    node.value = cur;
  }

  function rememberLayoutPreset(id) {
    try {
      if (id) window.localStorage.setItem(LAST_LAYOUT_KEY, String(id));
      else window.localStorage.removeItem(LAST_LAYOUT_KEY);
    } catch (e) {}
  }

  function lastLayoutPresetId() {
    try {
      return String(window.localStorage.getItem(LAST_LAYOUT_KEY) || "");
    } catch (e) {
      return "";
    }
  }

  function markLayoutListActive(id) {
    var list = $("emis-layout-list");
    if (!list) return;
    list.querySelectorAll(".emis-layout-row").forEach(function (r) {
      r.classList.toggle("is-active", !!(id && r.getAttribute("data-layout-id") === id));
    });
  }

  function openLastLayoutPreset(full) {
    var last = lastLayoutPresetId();
    if (!last || !full || !full.length) return;
    var found = null;
    for (var i = 0; i < full.length; i++) {
      if (full[i] && String(full[i].id) === last) {
        found = full[i];
        break;
      }
    }
    if (!found) {
      rememberLayoutPreset("");
      return;
    }
    var cur = $("emis-layout-id") ? String($("emis-layout-id").value || "") : "";
    if (cur && cur === last) {
      markLayoutListActive(last);
      return;
    }
    if (cur && layoutListInited) return;
    fillLayoutEditor(found);
    markLayoutListActive(found.id);
  }

  function loadLayoutPresets() {
    const list = $("emis-layout-list");
    if (list) busy("emis-layout-list", true);
    request("layout-presets")
      .then(function (res) {
        layoutPresetsFull = res.presets || [];
        layoutPresets = (res.presets_catalog || layoutPresetsFull || []).map(function (p) {
          return {
            id: p.id,
            name: p.name,
            aspect: p.aspect,
            kind: p.kind,
            is_default_for_aspect: p.is_default_for_aspect,
            is_global_default: p.is_global_default,
            elements: p.elements || [],
          };
        });
        // Prefer full rows (with elements) for apply; catalog rows may lack them.
        if (!layoutPresetsFull.length) layoutPresetsFull = layoutPresets.slice();
        const full = layoutPresetsFull;
        if (list) {
          list.innerHTML = "";
          if (!full.length) {
            list.innerHTML = "<p class=\"description\">No presets yet. Click New preset.</p>";
          } else {
            var activeId = ($("emis-layout-id") && $("emis-layout-id").value) || lastLayoutPresetId();
            full.forEach(function (p) {
              const row = document.createElement("button");
              row.type = "button";
              row.className = "button emis-layout-row";
              row.setAttribute("data-layout-id", p.id || "");
              row.style.display = "block";
              row.style.marginBottom = "6px";
              row.textContent =
                (p.name || p.id) +
                " · " +
                (p.aspect || "*") +
                (p.is_default_for_aspect ? " ★aspect" : "") +
                (p.is_global_default ? " ★global" : "");
              if (p.id && p.id === activeId) row.classList.add("is-active");
              row.addEventListener("click", function () {
                rememberLayoutPreset(p.id || "");
                markLayoutListActive(p.id || "");
                fillLayoutEditor(p);
              });
              list.appendChild(row);
            });
          }
          busy("emis-layout-list", false);
          openLastLayoutPreset(full);
          layoutListInited = true;
        }
        applyPageLayoutFromSettings();
        ["emis-pick", "emis-gen", "emis-lib"].forEach(function (pref) {
          const sel = $(pref + "-layout-preset");
          if (sel) {
            fillLayoutPresetSelect(sel, sel.value || "");
            bindPresetApplyControls(pref, sel);
          }
        });
        document.querySelectorAll('input[id$="-layout-enabled"]').forEach(function (el) {
          el.onchange = refreshAllRoleLocks;
        });
        refreshAllRoleOptions();
        refreshAllRoleLocks();
      })
      .catch(function (err) {
        busy("emis-layout-list", false);
        status(err.message, "err");
      });
  }

  function applyPageLayoutFromSettings() {
    if (!settings || !settings.pipelines) return;
    const map = { pick: "emis-pick", generate: "emis-gen", library: "emis-lib" };
    Object.keys(map).forEach(function (ch) {
      const pref = map[ch];
      const block = settings.pipelines[ch] || {};
      const en = $(pref + "-layout-enabled");
      const sel = $(pref + "-layout-preset");
      if (en) en.checked = !!block.layout_enabled;
      if (sel) {
        fillLayoutPresetSelect(sel, block.layout_preset || "");
        bindPresetApplyControls(pref, sel);
      }
      refreshRoleOptionsForListKey(pref);
    });
  }

  function layoutAspectRatio(aspect) {
    var map = {
      "1:1": 1,
      "16:9": 16 / 9,
      "9:16": 9 / 16,
      "4:3": 4 / 3,
      "3:4": 3 / 4,
      "3:2": 3 / 2,
      "2:3": 2 / 3,
      "*": 1,
    };
    return map[aspect] || 1;
  }

  function layoutDefaultElement(type) {
    if (type === "image_set") {
      return {
        role: "ingredients",
        type: "image_set",
        active: true,
        label: "Ingredients",
        placeholder: "Ingredients",
        left: 4,
        top: 72,
        box_w: 92,
        box_h: 22,
        slot_w: 18,
        slot_h: 18,
        gap: 2,
        direction: "row",
        columns: 4,
        max_items: 8,
        wrap: true,
        order: "as_given",
        float_pos: false,
        float_x_min: -8,
        float_x_max: 8,
        float_y_min: -8,
        float_y_max: 8,
        item_style: {
          opacity: 100,
          shape: "rect",
          radius: 0,
          scale: 1,
          rotation: 0,
          shadow: 0,
          shadow_angle: 135,
          shadow_blur: 8,
          shadow_offset: 6,
        },
      };
    }
    if (type === "image") {
      return {
        role: "hero",
        type: "image",
        active: true,
        label: "Hero",
        placeholder: "Hero image",
        left: 60,
        top: 20,
        box_w: 35,
        box_h: 40,
        float_pos: false,
        float_x_min: -8,
        float_x_max: 8,
        float_y_min: -8,
        float_y_max: 8,
        item_style: {
          opacity: 100,
          shape: "rect",
          radius: 0,
          scale: 1,
          rotation: 0,
          shadow: 0,
          shadow_angle: 135,
          shadow_blur: 8,
          shadow_offset: 6,
          h_align: "center",
          v_align: "middle",
        },
      };
    }
    return {
      role: "title",
      type: "text",
      active: true,
      label: "Title",
      placeholder: "Title text",
      left: 4,
      top: 6,
      box_w: 90,
      box_h: 12,
      size: 36,
      color: "#ffffff",
      font: "sans",
      font_custom: "",
      bold: false,
      italic: false,
      underline: false,
      stroke: 0,
      stroke_color: "#000000",
      opacity: 100,
      shadow: 0,
      shadow_angle: 135,
      shadow_blur: 0,
      shadow_offset: 4,
      rotation: 0,
      bg: false,
      bg_color: "#000000",
      bg_opacity: 55,
      bg_padding: 8,
      bg_radius: 4,
      bg_rotation: 0,
      apply_rot_overlay: false,
      max_chars: 48,
      max_lines: 2,
      text_direction: "horizontal",
      text_overflow: "wrap",
      size_to_content: false,
      h_align: "left",
      v_align: "top",
      letter_spacing: 0,
      line_height: 1.25,
      float_pos: false,
      float_x_min: -8,
      float_x_max: 8,
      float_y_min: -8,
      float_y_max: 8,
    };
  }

  function layoutZoneBox(el) {
    var type = (el && el.type) || "text";
    var bw = el && el.box_w != null ? Number(el.box_w) : type === "text" ? 40 : 20;
    var bh = el && el.box_h != null ? Number(el.box_h) : type === "text" ? 10 : 20;
    if (type === "image_set") {
      bw = el && el.box_w != null ? Number(el.box_w) : 92;
      bh = el && el.box_h != null ? Number(el.box_h) : 22;
    }
    if (isNaN(bw)) bw = 20;
    if (isNaN(bh)) bh = 10;
    return { w: Math.max(2, bw), h: Math.max(2, bh) };
  }

  function syncLayoutJsonFromState() {
    var ta = $("emis-layout-elements");
    if (!ta) return;
    layoutSyncingJson = true;
    ta.value = JSON.stringify(layoutElements, null, 2);
    layoutSyncingJson = false;
  }

  function cloneLayoutElements(els) {
    return JSON.parse(JSON.stringify(Array.isArray(els) ? els : []));
  }

  function layoutHistoryStoreKey(id) {
    var raw = String(id || "").trim();
    if (!raw) return "_draft";
    return raw.toLowerCase().replace(/[^a-z0-9_\-]+/g, "-").slice(0, 80) || "_draft";
  }

  function readLayoutHistoryStore() {
    try {
      var raw = window.localStorage.getItem(LAYOUT_HISTORY_STORE);
      if (!raw) return {};
      var data = JSON.parse(raw);
      return data && typeof data === "object" ? data : {};
    } catch (e) {
      return {};
    }
  }

  function writeLayoutHistoryStore(map) {
    try {
      window.localStorage.setItem(LAYOUT_HISTORY_STORE, JSON.stringify(map || {}));
    } catch (e) {
      /* quota / private mode */
    }
  }

  function persistLayoutHistory() {
    if (!layoutHistoryKey) return;
    var map = readLayoutHistoryStore();
    map[layoutHistoryKey] = {
      idx: layoutHistoryIdx,
      stack: layoutHistory,
      updated: Date.now(),
    };
    // keep store bounded
    var keys = Object.keys(map);
    if (keys.length > 40) {
      keys
        .map(function (k) {
          return { k: k, t: (map[k] && map[k].updated) || 0 };
        })
        .sort(function (a, b) {
          return a.t - b.t;
        })
        .slice(0, keys.length - 40)
        .forEach(function (row) {
          delete map[row.k];
        });
    }
    writeLayoutHistoryStore(map);
  }

  function updateLayoutHistoryButtons() {
    var u = $("emis-layout-undo");
    var r = $("emis-layout-redo");
    if (u) u.disabled = layoutHistoryIdx <= 0;
    if (r) r.disabled = layoutHistoryIdx < 0 || layoutHistoryIdx >= layoutHistory.length - 1;
  }

  function layoutStableStringify(v) {
    if (v == null || typeof v !== "object") return JSON.stringify(v);
    if (Array.isArray(v)) {
      return "[" + v.map(layoutStableStringify).join(",") + "]";
    }
    return (
      "{" +
      Object.keys(v)
        .sort()
        .map(function (k) {
          return JSON.stringify(k) + ":" + layoutStableStringify(v[k]);
        })
        .join(",") +
      "}"
    );
  }

  function layoutElementsJson(els) {
    try {
      return layoutStableStringify(els || []);
    } catch (e) {
      return "";
    }
  }

  function layoutEditorMatchesSnapshot() {
    if (!layoutSavedSnapshot) return false;
    var snap = layoutSavedSnapshot;
    var id = $("emis-layout-id") ? ($("emis-layout-id").value || "") : "";
    var name = $("emis-layout-name") ? ($("emis-layout-name").value || "") : "";
    var aspect = $("emis-layout-aspect") ? ($("emis-layout-aspect").value || "*") : "*";
    var kind = $("emis-layout-kind") && $("emis-layout-kind").value === "adaptive" ? "adaptive" : "fixed";
    var defAspect = $("emis-layout-default-aspect") ? !!$("emis-layout-default-aspect").checked : false;
    var defGlobal = $("emis-layout-default-global") ? !!$("emis-layout-default-global").checked : false;
    if ((snap.id || "") !== id) return false;
    if ((snap.name || "") !== name) return false;
    if ((snap.aspect || "*") !== aspect) return false;
    if ((snap.kind === "adaptive" ? "adaptive" : "fixed") !== kind) return false;
    if (!!snap.is_default_for_aspect !== defAspect) return false;
    if (!!snap.is_global_default !== defGlobal) return false;
    return layoutElementsJson(layoutElements) === layoutElementsJson(snap.elements);
  }

  function refreshLayoutPresetDirty() {
    markLayoutPresetDirty(!layoutEditorMatchesSnapshot());
  }

  function pushLayoutHistory() {
    if (layoutHistoryLock || layoutFormSyncing) return;
    var snap = {
      elements: cloneLayoutElements(layoutElements),
      selected: layoutSelected,
    };
    if (layoutHistoryIdx >= 0 && layoutHistory[layoutHistoryIdx]) {
      var cur = layoutHistory[layoutHistoryIdx];
      var sameEls = layoutElementsJson(cur.elements) === layoutElementsJson(snap.elements);
      if (sameEls && cur.selected === snap.selected) {
        updateLayoutHistoryButtons();
        return;
      }
      // Selecting another zone is not an edit — keep one history frame, stay clean.
      if (sameEls) {
        cur.selected = snap.selected;
        persistLayoutHistory();
        updateLayoutHistoryButtons();
        return;
      }
    }
    layoutHistory = layoutHistory.slice(0, layoutHistoryIdx + 1);
    layoutHistory.push(snap);
    while (layoutHistory.length > LAYOUT_HISTORY_MAX) {
      layoutHistory.shift();
      if (layoutHistoryIdx > 0) layoutHistoryIdx -= 1;
    }
    layoutHistoryIdx = layoutHistory.length - 1;
    updateLayoutHistoryButtons();
    persistLayoutHistory();
    refreshLayoutPresetDirty();
  }

  function applyLayoutHistoryState(state) {
    layoutHistoryLock = true;
    layoutElements = cloneLayoutElements(state && state.elements);
    layoutSelected =
      state && typeof state.selected === "number" ? state.selected : -1;
    if (layoutSelected >= layoutElements.length) {
      layoutSelected = layoutElements.length - 1;
    }
    if (layoutSelected < -1) layoutSelected = -1;
    syncLayoutJsonFromState();
    renderLayoutZoneList();
    renderLayoutZoneForm();
    renderLayoutCanvas();
    layoutHistoryLock = false;
    updateLayoutHistoryButtons();
    persistLayoutHistory();
    refreshLayoutPresetDirty();
  }

  function resetLayoutHistory() {
    layoutHistory = [];
    layoutHistoryIdx = -1;
    pushLayoutHistory();
  }

  function loadLayoutHistoryForKey(key, fallbackElements, fallbackSelected) {
    layoutHistoryKey = layoutHistoryStoreKey(key);
    var map = readLayoutHistoryStore();
    var entry = map[layoutHistoryKey];
    if (
      entry &&
      Array.isArray(entry.stack) &&
      entry.stack.length &&
      typeof entry.idx === "number"
    ) {
      layoutHistory = entry.stack.map(function (s) {
        return {
          elements: cloneLayoutElements(s && s.elements),
          selected: s && typeof s.selected === "number" ? s.selected : -1,
        };
      });
      layoutHistoryIdx = Math.max(0, Math.min(entry.idx, layoutHistory.length - 1));
      applyLayoutHistoryState(layoutHistory[layoutHistoryIdx]);
      return true;
    }
    layoutHistory = [];
    layoutHistoryIdx = -1;
    layoutElements = cloneLayoutElements(fallbackElements);
    layoutSelected =
      typeof fallbackSelected === "number" ? fallbackSelected : layoutElements.length ? 0 : -1;
    if (layoutSelected >= layoutElements.length) layoutSelected = layoutElements.length - 1;
    syncLayoutJsonFromState();
    renderLayoutZoneList();
    renderLayoutZoneForm();
    renderLayoutCanvas();
    pushLayoutHistory();
    return false;
  }

  function layoutUndo() {
    if (layoutHistoryIdx <= 0) return;
    layoutHistoryIdx -= 1;
    applyLayoutHistoryState(layoutHistory[layoutHistoryIdx]);
  }

  function layoutRedo() {
    if (layoutHistoryIdx < 0 || layoutHistoryIdx >= layoutHistory.length - 1) return;
    layoutHistoryIdx += 1;
    applyLayoutHistoryState(layoutHistory[layoutHistoryIdx]);
  }

  function deleteSelectedLayoutZone() {
    if (layoutSelected < 0 || !layoutElements[layoutSelected]) return;
    layoutElements.splice(layoutSelected, 1);
    var next = Math.min(layoutSelected, layoutElements.length - 1);
    setLayoutElements(layoutElements, next);
    pushLayoutHistory();
  }

  function setLayoutElements(els, selectIdx) {
    layoutElements = Array.isArray(els)
      ? els.map(function (e) {
          if (!e || typeof e !== "object") return {};
          try {
            return JSON.parse(JSON.stringify(e));
          } catch (err) {
            return Object.assign({}, e);
          }
        })
      : [];
    if (typeof selectIdx === "number") {
      layoutSelected = selectIdx;
    } else if (layoutSelected >= layoutElements.length) {
      layoutSelected = layoutElements.length - 1;
    }
    if (layoutSelected < -1) layoutSelected = -1;
    syncLayoutJsonFromState();
    renderLayoutZoneList();
    renderLayoutZoneForm();
    renderLayoutCanvas();
  }

  function selectLayoutZone(idx) {
    // Do not flush the form here: filling defaults (alt colors, float ranges, …)
    // was treated as an edit. Zone fields already persist on input/change.
    layoutSelected = idx;
    renderLayoutZoneList();
    renderLayoutZoneForm();
    renderLayoutCanvas();
  }

  function renderLayoutZoneList() {
    var list = $("emis-layout-zone-list");
    if (!list) return;
    list.innerHTML = "";
    if (!layoutElements.length) {
      list.innerHTML = '<p class="description">No zones. Add text, image, or image set.</p>';
      return;
    }
    layoutElements.forEach(function (el, i) {
      var btn = document.createElement("button");
      btn.type = "button";
      btn.className = "emis-layout-zone-chip" + (i === layoutSelected ? " is-selected" : "");
      btn.dataset.index = String(i);
      var type = el.type || "text";
      var isActive = el.active !== false && el.active !== 0 && el.active !== "0";
      if (!isActive) btn.className += " is-inactive";
      btn.innerHTML =
        '<span class="emis-layout-zone-chip__type">' +
        type +
        '</span> <strong>' +
        (el.role || "—") +
        "</strong>" +
        (isActive ? "" : ' <em class="emis-layout-zone-chip__off">off</em>');
      btn.addEventListener("click", function () {
        selectLayoutZone(i);
      });
      list.appendChild(btn);
    });
  }


  function applyLayoutZoneAltColors() {
    var prev = document.activeElement;
    var sx = window.scrollX || 0;
    var sy = window.scrollY || 0;
    var fill = $("emis-lz-color");
    var fillAlt = $("emis-lz-color-alt");
    var bg = $("emis-lz-bg-color");
    var bgAlt = $("emis-lz-bg-color-alt");
    var stroke = $("emis-lz-stroke-color");
    var strokeAlt = $("emis-lz-stroke-color-alt");
    if (!fillAlt && !bgAlt) {
      status("Alternate color fields missing — hard-refresh admin (Ctrl+F5).", "err");
      return false;
    }
    // 1) text alt from primary fill
    var textAlt = suggestAltFill(fill ? fill.value || "#ffffff" : "#ffffff");
    if (fillAlt) {
      fillAlt.value = textAlt;
      flashColorInput(fillAlt);
    }
    // 2) plate alt from primary plate + text alt (two-parameter dependency)
    var plateAlt = suggestAltBg(bg ? bg.value || "#000000" : "#000000", textAlt);
    if (bgAlt) {
      bgAlt.value = plateAlt;
      flashColorInput(bgAlt);
    }
    // 3) stroke color alt + seed numeric stroke/shadow alts from primary when empty
    if (stroke && strokeAlt) {
      strokeAlt.value = suggestAltFill(stroke.value || "#000000");
      flashColorInput(strokeAlt);
    }
    var seedPairs = [
      ["emis-lz-stroke", "emis-lz-stroke-alt"],
      ["emis-lz-shadow", "emis-lz-shadow-alt"],
      ["emis-lz-shadow-angle", "emis-lz-shadow-angle-alt"],
      ["emis-lz-shadow-blur", "emis-lz-shadow-blur-alt"],
      ["emis-lz-shadow-offset", "emis-lz-shadow-offset-alt"]
    ];
    seedPairs.forEach(function (pair) {
      var prim = $(pair[0]);
      var alt = $(pair[1]);
      if (!prim || !alt) return;
      if (alt.value === "" || alt.value == null) alt.value = prim.value;
    });
    // Patch state only — do NOT call full readLayoutZoneFormIntoState (it syncs JSON
    // textarea and steals scroll/focus toward the elements table).
    try {
      if (layoutSelected >= 0 && layoutElements[layoutSelected]) {
        var el = layoutElements[layoutSelected];
        el.color_alt = textAlt;
        el.bg_color_alt = plateAlt;
        if (fill) el.color = fill.value || el.color;
        if (bg) el.bg_color = bg.value || el.bg_color;
        if (strokeAlt) el.stroke_color_alt = strokeAlt.value || "";
        if ($("emis-lz-stroke-alt") && $("emis-lz-stroke-alt").value !== "") el.stroke_alt = parseInt($("emis-lz-stroke-alt").value, 10);
        if ($("emis-lz-shadow-alt") && $("emis-lz-shadow-alt").value !== "") el.shadow_alt = parseInt($("emis-lz-shadow-alt").value, 10);
        if ($("emis-lz-shadow-angle-alt") && $("emis-lz-shadow-angle-alt").value !== "") el.shadow_angle_alt = parseFloat($("emis-lz-shadow-angle-alt").value);
        if ($("emis-lz-shadow-blur-alt") && $("emis-lz-shadow-blur-alt").value !== "") el.shadow_blur_alt = parseInt($("emis-lz-shadow-blur-alt").value, 10);
        if ($("emis-lz-shadow-offset-alt") && $("emis-lz-shadow-offset-alt").value !== "") el.shadow_offset_alt = parseInt($("emis-lz-shadow-offset-alt").value, 10);
      }
      // Quiet JSON mirror without focusing the textarea
      var ta = $("emis-layout-elements");
      if (ta) {
        layoutSyncingJson = true;
        ta.value = JSON.stringify(layoutElements, null, 2);
        layoutSyncingJson = false;
      }
      if (typeof renderLayoutCanvas === "function") renderLayoutCanvas();
      if (typeof markLayoutPresetDirty === "function") markLayoutPresetDirty(true);
    } catch (err) {}
    restoreFocusAndScroll(prev, sx, sy);
    return true;
  }


  function markLayoutPresetDirty(on) {
    layoutPresetDirty = on !== false;
    var btn = $("emis-layout-save");
    if (btn) {
      if (layoutPresetDirty) btn.classList.add("emis-save-needs-attention");
      else btn.classList.remove("emis-save-needs-attention");
      btn.title = layoutPresetDirty ? "Unsaved changes — not in preset yet" : "";
    }
    var el = $("emis-layout-unsaved");
    if (el) el.setAttribute("aria-hidden", layoutPresetDirty ? "false" : "true");
    updateLayoutResetButton();
  }
  function clearLayoutPresetDirty() {
    markLayoutPresetDirty(false);
  }

  function updateLayoutResetButton() {
    var btn = $("emis-layout-reset");
    if (!btn) return;
    btn.disabled = !layoutPresetDirty || !layoutSavedSnapshot;
  }

  function captureLayoutSavedSnapshot(fromPreset) {
    if (fromPreset && typeof fromPreset === "object") {
      layoutSavedSnapshot = {
        id: fromPreset.id || "",
        name: fromPreset.name || "",
        aspect: fromPreset.aspect || "*",
        kind: fromPreset.kind === "adaptive" ? "adaptive" : "fixed",
        is_default_for_aspect: !!fromPreset.is_default_for_aspect,
        is_global_default: !!fromPreset.is_global_default,
        elements: cloneLayoutElements(Array.isArray(fromPreset.elements) ? fromPreset.elements : []),
        selected: Array.isArray(fromPreset.elements) && fromPreset.elements.length ? 0 : -1,
      };
    } else {
      // Capture current editor fields + zones (call after successful save).
      if (layoutSelected >= 0 && typeof readLayoutZoneFormIntoState === "function") {
        try { readLayoutZoneFormIntoState(); } catch (e) {}
      }
      layoutSavedSnapshot = {
        id: $("emis-layout-id") ? ($("emis-layout-id").value || "") : "",
        name: $("emis-layout-name") ? ($("emis-layout-name").value || "") : "",
        aspect: $("emis-layout-aspect") ? ($("emis-layout-aspect").value || "*") : "*",
        kind: $("emis-layout-kind") && $("emis-layout-kind").value === "adaptive" ? "adaptive" : "fixed",
        is_default_for_aspect: $("emis-layout-default-aspect") ? !!$("emis-layout-default-aspect").checked : false,
        is_global_default: $("emis-layout-default-global") ? !!$("emis-layout-default-global").checked : false,
        elements: cloneLayoutElements(layoutElements),
        selected: layoutSelected,
      };
    }
    updateLayoutResetButton();
  }

  function restoreLayoutSavedSnapshot() {
    if (!layoutSavedSnapshot) {
      status("Nothing to reset — open or save a preset first", "err");
      return;
    }
    var snap = layoutSavedSnapshot;
    layoutSlugManual = !!snap.id;
    if ($("emis-layout-id")) $("emis-layout-id").value = snap.id || "";
    if ($("emis-layout-name")) $("emis-layout-name").value = snap.name || "";
    if ($("emis-layout-aspect")) $("emis-layout-aspect").value = snap.aspect || "*";
    if ($("emis-layout-kind")) $("emis-layout-kind").value = snap.kind === "adaptive" ? "adaptive" : "fixed";
    if ($("emis-layout-default-aspect")) $("emis-layout-default-aspect").checked = !!snap.is_default_for_aspect;
    if ($("emis-layout-default-global")) $("emis-layout-default-global").checked = !!snap.is_global_default;
    layoutElements = cloneLayoutElements(snap.elements);
    layoutSelected = typeof snap.selected === "number" ? snap.selected : -1;
    if (layoutSelected >= layoutElements.length) layoutSelected = layoutElements.length - 1;
    if (layoutSelected < -1) layoutSelected = -1;
    // Drop undo stack back to this saved baseline
    layoutHistoryKey = layoutHistoryStoreKey(snap.id || "");
    layoutHistory = [
      {
        elements: cloneLayoutElements(layoutElements),
        selected: layoutSelected,
      },
    ];
    layoutHistoryIdx = 0;
    persistLayoutHistory();
    syncLayoutJsonFromState();
    renderLayoutZoneList();
    renderLayoutZoneForm();
    renderLayoutCanvas();
    updateLayoutHistoryButtons();
    clearLayoutPresetDirty();
    status("Reset to last saved version", "ok");
  }

  function bindLayoutAltColors() {
    if (window._emisLzAltBound) return;
    window._emisLzAltBound = true;
    function onPrimary(e) {
      var t = e.target;
      if (!t || !t.id) return;
      if (t.id !== "emis-lz-color" && t.id !== "emis-lz-bg-color" && t.id !== "emis-lz-stroke-color" && t.id !== "emis-lz-stroke" && t.id !== "emis-lz-shadow" && t.id !== "emis-lz-shadow-angle" && t.id !== "emis-lz-shadow-blur" && t.id !== "emis-lz-shadow-offset") return;
      var auto = $("emis-lz-auto-alt");
      if (!auto || !auto.checked) return;
      applyLayoutZoneAltColors();
    }
    document.addEventListener("input", onPrimary, true);
    document.addEventListener("change", onPrimary, true);
    document.addEventListener(
      "click",
      function (e) {
        var t = e.target;
        if (!t) return;
        var btn =
          t.id === "emis-lz-recalc-alt"
            ? t
            : t.closest
              ? t.closest("#emis-lz-recalc-alt")
              : null;
        if (!btn) return;
        e.preventDefault();
        e.stopPropagation();
        applyLayoutZoneAltColors();
      },
      true
    );
  }



  function isLayoutPlaceholderUrl(s) {
    s = String(s || "").trim();
    if (!s) return false;
    return /^https?:\/\//i.test(s) || s.indexOf("data:image/") === 0;
  }

  function updatePlaceholderFieldForType(type) {
    var lab = $("emis-lz-placeholder-label");
    var inp = $("emis-lz-placeholder");
    var hint = $("emis-lz-placeholder-hint");
    type = type || "text";
    if (type === "image" || type === "image_set") {
      if (lab) lab.textContent = "Placeholder URL (canvas preview)";
      if (inp) {
        inp.type = "url";
        inp.placeholder = "https://example.com/sample.jpg";
      }
      if (hint) {
        hint.textContent =
          type === "image_set"
            ? "Paste an image URL — canvas shows it in each slot (same idea as sample text for text zones)."
            : "Paste an image URL — canvas shows the picture so you can judge crop, size and placement.";
      }
    } else {
      if (lab) lab.textContent = "Placeholder (canvas preview)";
      if (inp) {
        inp.type = "text";
        inp.placeholder = "Type sample text to preview wrap / expand";
      }
      if (hint) hint.textContent = "";
    }
  }

  function renderLayoutZoneForm() {
    bindLayoutAltColors();
    var form = $("emis-layout-zone-form");
    if (!form) return;
    layoutFormSyncing = true;
    try {
    if (layoutSelected < 0 || !layoutElements[layoutSelected]) {
      form.hidden = true;
      return;
    }
    form.hidden = false;
    var el = layoutElements[layoutSelected];
    var type = el.type || "text";
    var role = el.role || "";
    if ($("emis-lz-active")) {
      // Default true when property missing (legacy presets).
      $("emis-lz-active").checked = el.active !== false && el.active !== 0 && el.active !== "0";
    }
    var known = ["title", "subtitle", "time", "cta", "badge", "ingredient", "ingredients", "hero"];
    var roleSel = $("emis-lz-role");
    var customWrap = $("emis-lz-role-custom-wrap");
    if (known.indexOf(role) >= 0) {
      roleSel.value = role;
      customWrap.hidden = true;
    } else {
      roleSel.value = "custom";
      customWrap.hidden = false;
      $("emis-lz-role-custom").value = role;
    }
    $("emis-lz-type").value = type;
    $("emis-lz-label").value = el.label || "";
    updatePlaceholderFieldForType(type);
    if ($("emis-lz-placeholder")) $("emis-lz-placeholder").value = el.placeholder || "";
    $("emis-lz-left").value = el.left != null ? el.left : 4;
    $("emis-lz-top").value = el.top != null ? el.top : 4;
    $("emis-lz-box-w").value = el.box_w != null ? el.box_w : "";
    $("emis-lz-box-h").value = el.box_h != null ? el.box_h : "";
    if ($("emis-lz-float-pos")) $("emis-lz-float-pos").checked = !!el.float_pos;
    if ($("emis-lz-float-x-min")) $("emis-lz-float-x-min").value = el.float_x_min != null ? el.float_x_min : -8;
    if ($("emis-lz-float-x-max")) $("emis-lz-float-x-max").value = el.float_x_max != null ? el.float_x_max : 8;
    if ($("emis-lz-float-y-min")) $("emis-lz-float-y-min").value = el.float_y_min != null ? el.float_y_min : -8;
    if ($("emis-lz-float-y-max")) $("emis-lz-float-y-max").value = el.float_y_max != null ? el.float_y_max : 8;
    $("emis-lz-text-fields").hidden = type !== "text";
    if ($("emis-lz-image-fields")) {
      $("emis-lz-image-fields").hidden = type !== "image" && type !== "image_set";
    }
    $("emis-lz-set-fields").hidden = type !== "image_set";
    if (type === "text") {
      $("emis-lz-size").value = el.size != null ? el.size : 28;
      $("emis-lz-color").value = el.color || "#ffffff";
      if ($("emis-lz-color-alt")) $("emis-lz-color-alt").value = el.color_alt || suggestAltFill(el.color || "#ffffff");
      if ($("emis-lz-adaptive-color")) $("emis-lz-adaptive-color").checked = !!el.adaptive_color;
      if ($("emis-lz-font")) {
        $("emis-lz-font").innerHTML = fontSelectOptionsHtml();
        $("emis-lz-font").value = el.font || "sans";
        if (!$("emis-lz-font").value) $("emis-lz-font").value = "sans";
      }
      if ($("emis-lz-font-custom")) {
        // Only restore custom file when font key is custom; otherwise leave empty
        // so a later read cannot promote mono → custom.
        var fontKey = el.font || "sans";
        fillFontSelect($("emis-lz-font-custom"), fontKey === "custom" ? (el.font_custom || "") : "");
      }
      // custom file only applies when font === "custom" (same as MCP / FontResolver).
      syncFontCustomVisibility();
      $("emis-lz-bold").checked = !!el.bold;
      $("emis-lz-italic").checked = !!el.italic;
      if ($("emis-lz-underline")) $("emis-lz-underline").checked = !!el.underline;
      if ($("emis-lz-opacity")) $("emis-lz-opacity").value = el.opacity != null ? el.opacity : 100;
      if ($("emis-lz-stroke")) $("emis-lz-stroke").value = el.stroke != null ? el.stroke : 0;
      if ($("emis-lz-stroke-color")) $("emis-lz-stroke-color").value = el.stroke_color || "#000000";
      if ($("emis-lz-stroke-opacity")) $("emis-lz-stroke-opacity").value = el.stroke_opacity != null ? el.stroke_opacity : 100;
      if ($("emis-lz-stroke-alt")) $("emis-lz-stroke-alt").value = el.stroke_alt !== "" && el.stroke_alt != null ? el.stroke_alt : "";
      if ($("emis-lz-stroke-color-alt")) $("emis-lz-stroke-color-alt").value = el.stroke_color_alt || suggestAltFill(el.stroke_color || "#000000");
      if ($("emis-lz-stroke-opacity-alt")) $("emis-lz-stroke-opacity-alt").value = el.stroke_opacity_alt !== "" && el.stroke_opacity_alt != null ? el.stroke_opacity_alt : "";
      if ($("emis-lz-rotation")) $("emis-lz-rotation").value = el.rotation != null ? el.rotation : 0;
      if ($("emis-lz-apply-rot-bg")) $("emis-lz-apply-rot-bg").checked = !!el.apply_rot_overlay;
      if ($("emis-lz-shadow")) $("emis-lz-shadow").value = el.shadow != null ? el.shadow : 0;
      if ($("emis-lz-shadow-angle")) $("emis-lz-shadow-angle").value = el.shadow_angle != null ? el.shadow_angle : 135;
      if ($("emis-lz-shadow-blur")) $("emis-lz-shadow-blur").value = el.shadow_blur != null ? el.shadow_blur : 0;
      if ($("emis-lz-shadow-offset")) $("emis-lz-shadow-offset").value = el.shadow_offset != null ? el.shadow_offset : 4;
      if ($("emis-lz-shadow-alt")) $("emis-lz-shadow-alt").value = el.shadow_alt !== "" && el.shadow_alt != null ? el.shadow_alt : "";
      if ($("emis-lz-shadow-angle-alt")) $("emis-lz-shadow-angle-alt").value = el.shadow_angle_alt !== "" && el.shadow_angle_alt != null ? el.shadow_angle_alt : "";
      if ($("emis-lz-shadow-blur-alt")) $("emis-lz-shadow-blur-alt").value = el.shadow_blur_alt !== "" && el.shadow_blur_alt != null ? el.shadow_blur_alt : "";
      if ($("emis-lz-shadow-offset-alt")) $("emis-lz-shadow-offset-alt").value = el.shadow_offset_alt !== "" && el.shadow_offset_alt != null ? el.shadow_offset_alt : "";
      if ($("emis-lz-bg")) $("emis-lz-bg").checked = !!el.bg;
      if ($("emis-lz-bg-color")) $("emis-lz-bg-color").value = el.bg_color || "#000000";
      if ($("emis-lz-bg-color-alt")) {
        var _ta = el.color_alt || suggestAltFill(el.color || "#ffffff");
        $("emis-lz-bg-color-alt").value = el.bg_color_alt || suggestAltBg(el.bg_color || "#000000", _ta);
      }
      if ($("emis-lz-bg-opacity")) $("emis-lz-bg-opacity").value = el.bg_opacity != null ? el.bg_opacity : 55;
      if ($("emis-lz-bg-padding")) $("emis-lz-bg-padding").value = el.bg_padding != null ? el.bg_padding : 8;
      if ($("emis-lz-bg-radius")) $("emis-lz-bg-radius").value = el.bg_radius != null ? el.bg_radius : 4;
      if ($("emis-lz-bg-rotation")) $("emis-lz-bg-rotation").value = el.bg_rotation != null ? el.bg_rotation : 0;
      if ($("emis-lz-text-direction")) {
        $("emis-lz-text-direction").value = el.text_direction === "vertical" ? "vertical" : "horizontal";
      }
      if ($("emis-lz-text-overflow")) {
        $("emis-lz-text-overflow").value = el.text_overflow === "expand" ? "expand" : "wrap";
      }
      if ($("emis-lz-size-to-content")) {
        $("emis-lz-size-to-content").checked = !!el.size_to_content;
      }
      if ($("emis-lz-h-align")) $("emis-lz-h-align").value = el.h_align || "left";
      if ($("emis-lz-v-align")) $("emis-lz-v-align").value = el.v_align || "top";
      if ($("emis-lz-letter-spacing")) $("emis-lz-letter-spacing").value = el.letter_spacing != null ? el.letter_spacing : 0;
      if ($("emis-lz-line-height")) $("emis-lz-line-height").value = el.line_height != null ? el.line_height : 1.25;
      $("emis-lz-max-chars").value = el.max_chars != null ? el.max_chars : 48;
      $("emis-lz-max-lines").value = el.max_lines != null ? el.max_lines : 2;
    }
    if (type === "image" || type === "image_set") {
      var st = el.item_style && typeof el.item_style === "object" ? el.item_style : {};
      if ($("emis-lz-img-opacity")) $("emis-lz-img-opacity").value = st.opacity != null ? st.opacity : 100;
      if ($("emis-lz-img-shape")) $("emis-lz-img-shape").value = st.shape || "rect";
      if ($("emis-lz-img-radius")) $("emis-lz-img-radius").value = st.radius != null ? st.radius : 0;
      if ($("emis-lz-img-scale")) $("emis-lz-img-scale").value = st.scale != null ? st.scale : 1;
      if ($("emis-lz-img-rotation")) $("emis-lz-img-rotation").value = st.rotation != null ? st.rotation : 0;
      if ($("emis-lz-img-shadow")) $("emis-lz-img-shadow").value = st.shadow != null ? st.shadow : 0;
      if ($("emis-lz-img-shadow-angle")) $("emis-lz-img-shadow-angle").value = st.shadow_angle != null ? st.shadow_angle : 135;
      if ($("emis-lz-img-shadow-blur")) $("emis-lz-img-shadow-blur").value = st.shadow_blur != null ? st.shadow_blur : 8;
      if ($("emis-lz-img-shadow-offset")) $("emis-lz-img-shadow-offset").value = st.shadow_offset != null ? st.shadow_offset : 6;
      if ($("emis-lz-img-h-align")) $("emis-lz-img-h-align").value = st.h_align || "center";
      if ($("emis-lz-img-v-align")) $("emis-lz-img-v-align").value = st.v_align || "middle";
    }
    if (type === "image_set") {
      $("emis-lz-slot-w").value = el.slot_w != null ? el.slot_w : 18;
      $("emis-lz-slot-h").value = el.slot_h != null ? el.slot_h : 18;
      $("emis-lz-gap").value = el.gap != null ? el.gap : 2;
      $("emis-lz-direction").value = el.direction || "row";
      $("emis-lz-columns").value = el.columns != null ? el.columns : 4;
      $("emis-lz-max-items").value = el.max_items != null ? el.max_items : 8;
      $("emis-lz-wrap").checked = el.wrap !== false;
      $("emis-lz-order").value = el.order === "reverse" ? "reverse" : "as_given";
    }
    var title = $("emis-layout-zone-form-title");
    if (title) title.textContent = "Zone " + (layoutSelected + 1) + " · " + (el.role || type);
    updateLayoutZoneConditionalFields(el);
    } finally {
      layoutFormSyncing = false;
    }
  }

  function updateLayoutZoneConditionalFields(el) {
    el = el || (layoutSelected >= 0 ? layoutElements[layoutSelected] : null) || {};
    var type = el.type || ($("emis-lz-type") && $("emis-lz-type").value) || "text";
    updatePlaceholderFieldForType(type);
    var overflow = $("emis-lz-text-overflow") ? $("emis-lz-text-overflow").value : (el.text_overflow || "wrap");
    var isWrap = overflow !== "expand";
    var maxCharsLab = $("emis-lz-wrap-limits-max-chars");
    var maxLinesLab = $("emis-lz-wrap-limits-max-lines");
    if (maxCharsLab) maxCharsLab.hidden = type !== "text" || !isWrap;
    if (maxLinesLab) maxLinesLab.hidden = type !== "text" || !isWrap;
    var hint = $("emis-lz-overflow-hint");
    if (hint) {
      if (type !== "text") {
        hint.textContent = "";
      } else if (isWrap) {
        hint.textContent =
          "Wrap in box: placeholder stays inside Box W×H. Max lines cuts extra lines; max chars truncates text. Try a long placeholder.";
      } else {
        hint.textContent =
          "Expand zone: as you type a longer placeholder, the zone box grows on the canvas (height for horizontal, width for vertical).";
      }
    }
    var dir = $("emis-lz-direction") ? $("emis-lz-direction").value : el.direction || "row";
    var colsWrap = $("emis-lz-columns-wrap");
    if (colsWrap) colsWrap.hidden = type !== "image_set" || dir !== "grid";
    // Background subfields only when enabled
    var bgOn = $("emis-lz-bg") ? $("emis-lz-bg").checked : !!el.bg;
    ["emis-lz-bg-color", "emis-lz-bg-opacity", "emis-lz-bg-padding", "emis-lz-bg-radius", "emis-lz-bg-rotation"].forEach(function (id) {
      var node = $(id);
      if (!node || !node.parentElement) return;
      node.parentElement.hidden = type !== "text" || !bgOn;
    });
  }

  function readLayoutZoneFormIntoState() {
    if (layoutSelected < 0 || !layoutElements[layoutSelected]) return;
    var el = layoutElements[layoutSelected];
    if ($("emis-lz-active")) {
      el.active = !!$("emis-lz-active").checked;
    } else if (el.active === undefined) {
      el.active = true;
    }
    var roleSel = $("emis-lz-role").value;
    el.role =
      roleSel === "custom"
        ? String($("emis-lz-role-custom").value || "")
            .toLowerCase()
            .replace(/[^a-z0-9_\-]/g, "")
        : roleSel;
    el.type = $("emis-lz-type").value;
    el.label = $("emis-lz-label").value;
    el.placeholder = $("emis-lz-placeholder") ? $("emis-lz-placeholder").value : (el.placeholder || "");
    el.left = parseFloat($("emis-lz-left").value);
    el.top = parseFloat($("emis-lz-top").value);
    if (isNaN(el.left)) el.left = 0;
    if (isNaN(el.top)) el.top = 0;
    var bw = parseFloat($("emis-lz-box-w").value);
    var bh = parseFloat($("emis-lz-box-h").value);
    el.box_w = isNaN(bw) ? null : bw;
    el.box_h = isNaN(bh) ? null : bh;
    el.float_pos = $("emis-lz-float-pos") ? !!$("emis-lz-float-pos").checked : !!el.float_pos;
    el.float_x_min = $("emis-lz-float-x-min") && $("emis-lz-float-x-min").value !== "" ? parseInt($("emis-lz-float-x-min").value, 10) : -8;
    el.float_x_max = $("emis-lz-float-x-max") && $("emis-lz-float-x-max").value !== "" ? parseInt($("emis-lz-float-x-max").value, 10) : 8;
    el.float_y_min = $("emis-lz-float-y-min") && $("emis-lz-float-y-min").value !== "" ? parseInt($("emis-lz-float-y-min").value, 10) : -8;
    el.float_y_max = $("emis-lz-float-y-max") && $("emis-lz-float-y-max").value !== "" ? parseInt($("emis-lz-float-y-max").value, 10) : 8;
    if (isNaN(el.float_x_min)) el.float_x_min = -8;
    if (isNaN(el.float_x_max)) el.float_x_max = 8;
    if (isNaN(el.float_y_min)) el.float_y_min = -8;
    if (isNaN(el.float_y_max)) el.float_y_max = 8;
    if (el.type === "text") {
      el.size = parseInt($("emis-lz-size").value, 10) || 28;
      el.color = $("emis-lz-color").value || "#ffffff";
      el.color_alt = $("emis-lz-color-alt") ? $("emis-lz-color-alt").value || "" : (el.color_alt || "");
      el.adaptive_color = $("emis-lz-adaptive-color") ? !!$("emis-lz-adaptive-color").checked : !!el.adaptive_color;
      el.font = $("emis-lz-font").value || "sans";
      el.font_custom = $("emis-lz-font-custom") ? $("emis-lz-font-custom").value || "" : "";
      // FontResolver only uses font_custom when font === "custom".
      // If the user picked a builtin (mono/sans/…), keep that choice and drop leftover custom file.
      // (Old auto-promote to "custom" made Mono snap back to custom whenever font_custom had a value.)
      if (el.font !== "custom") {
        el.font_custom = "";
        if ($("emis-lz-font-custom")) $("emis-lz-font-custom").value = "";
      }
      el.bold = $("emis-lz-bold").checked;
      el.italic = $("emis-lz-italic").checked;
      el.underline = $("emis-lz-underline") ? $("emis-lz-underline").checked : !!el.underline;
      el.opacity = $("emis-lz-opacity") ? parseInt($("emis-lz-opacity").value, 10) || 0 : 100;
      el.stroke = $("emis-lz-stroke") ? parseInt($("emis-lz-stroke").value, 10) || 0 : 0;
      el.stroke_color = $("emis-lz-stroke-color") ? $("emis-lz-stroke-color").value || "#000000" : "#000000";
      el.stroke_opacity = $("emis-lz-stroke-opacity") ? parseInt($("emis-lz-stroke-opacity").value, 10) : 100;
      if (isNaN(el.stroke_opacity)) el.stroke_opacity = 100;
      el.stroke_alt = $("emis-lz-stroke-alt") && $("emis-lz-stroke-alt").value !== "" ? parseInt($("emis-lz-stroke-alt").value, 10) : "";
      el.stroke_color_alt = $("emis-lz-stroke-color-alt") ? $("emis-lz-stroke-color-alt").value || "" : (el.stroke_color_alt || "");
      el.stroke_opacity_alt = $("emis-lz-stroke-opacity-alt") && $("emis-lz-stroke-opacity-alt").value !== "" ? parseInt($("emis-lz-stroke-opacity-alt").value, 10) : "";
      el.rotation = $("emis-lz-rotation") ? parseFloat($("emis-lz-rotation").value) || 0 : 0;
      el.apply_rot_overlay = $("emis-lz-apply-rot-bg") ? $("emis-lz-apply-rot-bg").checked : !!el.apply_rot_overlay;
      el.shadow = $("emis-lz-shadow") ? parseInt($("emis-lz-shadow").value, 10) || 0 : 0;
      el.shadow_angle = $("emis-lz-shadow-angle") ? parseFloat($("emis-lz-shadow-angle").value) || 135 : 135;
      el.shadow_blur = $("emis-lz-shadow-blur") ? parseInt($("emis-lz-shadow-blur").value, 10) || 0 : 0;
      el.shadow_offset = $("emis-lz-shadow-offset") ? parseInt($("emis-lz-shadow-offset").value, 10) || 0 : 4;
      el.shadow_alt = $("emis-lz-shadow-alt") && $("emis-lz-shadow-alt").value !== "" ? parseInt($("emis-lz-shadow-alt").value, 10) : "";
      el.shadow_angle_alt = $("emis-lz-shadow-angle-alt") && $("emis-lz-shadow-angle-alt").value !== "" ? parseFloat($("emis-lz-shadow-angle-alt").value) : "";
      el.shadow_blur_alt = $("emis-lz-shadow-blur-alt") && $("emis-lz-shadow-blur-alt").value !== "" ? parseInt($("emis-lz-shadow-blur-alt").value, 10) : "";
      el.shadow_offset_alt = $("emis-lz-shadow-offset-alt") && $("emis-lz-shadow-offset-alt").value !== "" ? parseInt($("emis-lz-shadow-offset-alt").value, 10) : "";
      el.bg = $("emis-lz-bg") ? $("emis-lz-bg").checked : false;
      el.bg_color = $("emis-lz-bg-color") ? $("emis-lz-bg-color").value || "#000000" : "#000000";
      el.bg_color_alt = $("emis-lz-bg-color-alt") ? $("emis-lz-bg-color-alt").value || "" : (el.bg_color_alt || "");
      el.bg_opacity = $("emis-lz-bg-opacity") ? parseInt($("emis-lz-bg-opacity").value, 10) || 0 : 55;
      el.bg_padding = $("emis-lz-bg-padding") ? parseInt($("emis-lz-bg-padding").value, 10) || 0 : 8;
      el.bg_radius = $("emis-lz-bg-radius") ? parseInt($("emis-lz-bg-radius").value, 10) || 0 : 4;
      el.bg_rotation = $("emis-lz-bg-rotation") ? parseFloat($("emis-lz-bg-rotation").value) || 0 : 0;
      // Separate rotations; checkbox links them (same as caption overlay behavior)
      if (el.apply_rot_overlay) {
        el.bg_rotation = el.rotation;
        if ($("emis-lz-bg-rotation")) $("emis-lz-bg-rotation").value = el.rotation;
      }
      el.text_direction = $("emis-lz-text-direction")
        ? $("emis-lz-text-direction").value === "vertical"
          ? "vertical"
          : "horizontal"
        : el.text_direction || "horizontal";
      el.text_overflow = $("emis-lz-text-overflow")
        ? $("emis-lz-text-overflow").value === "expand"
          ? "expand"
          : "wrap"
        : el.text_overflow || "wrap";
      el.size_to_content = $("emis-lz-size-to-content") ? !!$("emis-lz-size-to-content").checked : !!el.size_to_content;
      el.h_align = $("emis-lz-h-align") ? $("emis-lz-h-align").value || "left" : el.h_align || "left";
      el.v_align = $("emis-lz-v-align") ? $("emis-lz-v-align").value || "top" : el.v_align || "top";
      el.letter_spacing = $("emis-lz-letter-spacing") ? parseInt($("emis-lz-letter-spacing").value, 10) || 0 : el.letter_spacing || 0;
      el.line_height = $("emis-lz-line-height") ? parseFloat($("emis-lz-line-height").value) || 1.25 : el.line_height || 1.25;
      el.max_chars = parseInt($("emis-lz-max-chars").value, 10) || 0;
      el.max_lines = parseInt($("emis-lz-max-lines").value, 10) || 0;
    }
    if (el.type === "image" || el.type === "image_set") {
      el.item_style = {
        opacity: $("emis-lz-img-opacity") ? parseInt($("emis-lz-img-opacity").value, 10) || 0 : 100,
        shape: $("emis-lz-img-shape") ? $("emis-lz-img-shape").value || "rect" : "rect",
        radius: $("emis-lz-img-radius") ? parseInt($("emis-lz-img-radius").value, 10) || 0 : 0,
        scale: $("emis-lz-img-scale") ? parseFloat($("emis-lz-img-scale").value) || 1 : 1,
        rotation: $("emis-lz-img-rotation") ? parseFloat($("emis-lz-img-rotation").value) || 0 : 0,
        shadow: $("emis-lz-img-shadow") ? parseInt($("emis-lz-img-shadow").value, 10) || 0 : 0,
        shadow_angle: $("emis-lz-img-shadow-angle") ? parseFloat($("emis-lz-img-shadow-angle").value) || 135 : 135,
        shadow_blur: $("emis-lz-img-shadow-blur") ? parseInt($("emis-lz-img-shadow-blur").value, 10) || 0 : 8,
        shadow_offset: $("emis-lz-img-shadow-offset") ? parseInt($("emis-lz-img-shadow-offset").value, 10) || 0 : 6,
        h_align: $("emis-lz-img-h-align") ? $("emis-lz-img-h-align").value || "center" : "center",
        v_align: $("emis-lz-img-v-align") ? $("emis-lz-img-v-align").value || "middle" : "middle",
      };
    }
    if (el.type === "image_set") {
      el.slot_w = parseFloat($("emis-lz-slot-w").value) || 18;
      el.slot_h = parseFloat($("emis-lz-slot-h").value) || 18;
      el.gap = parseFloat($("emis-lz-gap").value);
      if (isNaN(el.gap)) el.gap = 2;
      el.direction = $("emis-lz-direction").value;
      el.columns = parseInt($("emis-lz-columns").value, 10) || 4;
      el.max_items = parseInt($("emis-lz-max-items").value, 10) || 8;
      el.wrap = $("emis-lz-wrap").checked;
      el.order = $("emis-lz-order").value;
    }
    layoutElements[layoutSelected] = el;
    syncLayoutJsonFromState();
    renderLayoutZoneList();
    renderLayoutCanvas();
  }

  function startLayoutDrag(ev, idx, mode, left, top, box) {
    var canvas = $("emis-layout-canvas");
    if (!canvas || ev.button !== 0) return;
    ev.preventDefault();
    ev.stopPropagation();
    selectLayoutZone(idx);
    var rect = canvas.getBoundingClientRect();
    layoutDrag = {
      mode: mode || "move",
      index: idx,
      startX: ev.clientX,
      startY: ev.clientY,
      origLeft: left,
      origTop: top,
      origW: box.w,
      origH: box.h,
      rectW: rect.width,
      rectH: rect.height,
    };
  }


  /** Resolve text-zone style for canvas: primary or authored alt pair. */
  function layoutZonePreviewStyle(el) {
    el = el || {};
    var useAlt = !!layoutCanvasShowAlt;
    function pick(prim, alt, fallback) {
      if (useAlt && alt !== undefined && alt !== null && alt !== "") return alt;
      if (prim !== undefined && prim !== null && prim !== "") return prim;
      return fallback;
    }
    return {
      color: pick(el.color, el.color_alt, "#ffffff"),
      bg_color: pick(el.bg_color, el.bg_color_alt, "#000000"),
      stroke: (function () {
        if (useAlt && el.stroke_alt !== undefined && el.stroke_alt !== null && el.stroke_alt !== "" && Number(el.stroke_alt) > 0) {
          return Number(el.stroke_alt) || 0;
        }
        return Number(el.stroke) || 0;
      })(),
      stroke_color: pick(el.stroke_color, el.stroke_color_alt, "#000000"),
      stroke_opacity: (function () {
        if (useAlt && el.stroke_opacity_alt !== undefined && el.stroke_opacity_alt !== null && el.stroke_opacity_alt !== "") {
          var va = Number(el.stroke_opacity_alt);
          return isNaN(va) ? 100 : va;
        }
        var v = Number(el.stroke_opacity);
        return isNaN(v) ? 100 : v;
      })(),
      shadow: Number(pick(el.shadow, el.shadow_alt, 0)) || 0,
      shadow_angle: Number(pick(el.shadow_angle, el.shadow_angle_alt, 135)),
      shadow_blur: Number(pick(el.shadow_blur, el.shadow_blur_alt, 0)) || 0,
      shadow_offset: Number(pick(el.shadow_offset, el.shadow_offset_alt, 4)),
    };
  }

  function renderLayoutCanvas() {
    var canvas = $("emis-layout-canvas");
    if (!canvas) return;
    var aspect = ($("emis-layout-aspect") && $("emis-layout-aspect").value) || "1:1";
    canvas.style.aspectRatio = layoutAspectRatio(aspect) + " / 1";
    canvas.innerHTML = "";
    layoutElements.forEach(function (el, idx) {
      if (!el || typeof el !== "object") return;
      var type = el.type || "text";
      var left = Number(el.left);
      var top = Number(el.top);
      if (isNaN(left)) left = 4;
      if (isNaN(top)) top = 4;
      var box = layoutZoneBox(el);
      var zone = document.createElement("div");
      var isVertical = type === "text" && el.text_direction === "vertical";
      zone.className =
        "emis-layout-canvas__zone" +
        (type === "image_set" ? " is-set" : type === "image" ? " is-image" : type === "text" ? " is-text" : "") +
        (isVertical ? " is-vertical" : "") +
        (idx === layoutSelected ? " is-selected" : "");
      zone.style.left = left + "%";
      zone.style.top = top + "%";
      var drawW = box.w;
      var drawH = box.h;
      var ph = (el.placeholder && String(el.placeholder).trim()) || "";
            if (type === "text") {
        // Approximate final text fit on canvas so preview matches render intent.
        var sample = ph || el.label || el.role || "Text sample";
        if (el.max_chars && sample.length > el.max_chars && el.text_overflow !== "expand") {
          sample = sample.slice(0, el.max_chars);
        }
        // Font size is absolute px on the output image. Scale preview by
        // canvas_width / ref_output_width so chars-per-line matches render.
        var fontPx = Math.max(8, Number(el.size) || 28);
        var canvasNode = $("emis-layout-canvas");
        var canvasW = canvasNode ? canvasNode.clientWidth || 400 : 400;
        var canvasH = canvasNode ? canvasNode.clientHeight || 400 : 400;
        var aspectStr = ($("emis-layout-aspect") && $("emis-layout-aspect").value) || "1:1";
        var ar = layoutAspectRatio(aspectStr); // width/height
        // Typical generate long edge 1920 / short 1080.
        var refW, refH;
        if (ar >= 1) {
          refW = 1920;
          refH = Math.round(1920 / ar);
        } else {
          refH = 1920;
          refW = Math.round(1920 * ar);
        }
        var previewScale = Math.max(0.08, Math.min(2, canvasW / Math.max(1, refW)));
        var previewPx = Math.max(5, fontPx * previewScale);
        // Usable zone width in canvas px (reserve stroke each side — same as server).
        var strokeReserve = Math.max(0, Number(el.stroke) || 0) * 2 * Math.max(0.35, previewScale);
        var boxPxW = Math.max(16, (drawW / 100) * canvasW - strokeReserve);
        // Real glyph metrics via offscreen canvas — closer to CSS + server metrics.
        var measureCtx = null;
        try {
          var mcv = document.createElement("canvas");
          measureCtx = mcv.getContext("2d");
          if (measureCtx) {
            var fw = el.bold ? "700 " : "400 ";
            var ff = "system-ui, -apple-system, 'Segoe UI', sans-serif";
            var fk = el.font || "sans";
            if (fk === "custom" && el.font_custom) {
              var fam = typeof customFontFamily === "function" ? customFontFamily(el.font_custom) : "";
              if (fam) ff = '"' + fam + '", ' + ff;
            } else if (String(fk).indexOf("serif") >= 0) {
              ff = "Georgia, 'Times New Roman', serif";
            } else if (String(fk).indexOf("mono") >= 0) {
              ff = "ui-monospace, Consolas, monospace";
            }
            measureCtx.font = fw + previewPx + "px " + ff;
          }
        } catch (eMeas) {
          measureCtx = null;
        }
        function measureLine(s) {
          if (measureCtx) {
            try {
              var w = measureCtx.measureText(String(s)).width;
              var ls = Number(el.letter_spacing);
              if (!isNaN(ls) && ls !== 0 && String(s).length > 1) {
                w += ls * Math.max(0.35, previewScale) * (String(s).length - 1);
              }
              return w;
            } catch (e2) {}
          }
          return String(s).length * previewPx * 0.55;
        }
        // Hard wrap by pixel width so long tokens without spaces still break.
        function wrapSample(text, maxPx) {
          maxPx = Math.max(8, maxPx);
          var out = [];
          var words = String(text).split(/(\s+)/);
          var cur = "";
          function flush() {
            if (cur.replace(/\s+$/, "").length) out.push(cur.replace(/\s+$/, ""));
            cur = "";
          }
          function hardBreak(token) {
            var rest = token;
            while (rest.length) {
              if (measureLine(rest) <= maxPx) {
                cur = rest;
                return;
              }
              var lo = 1, hi = rest.length, best = 1;
              while (lo <= hi) {
                var mid = (lo + hi) >> 1;
                if (measureLine(rest.slice(0, mid)) <= maxPx) {
                  best = mid;
                  lo = mid + 1;
                } else {
                  hi = mid - 1;
                }
              }
              out.push(rest.slice(0, best));
              rest = rest.slice(best);
            }
            cur = "";
          }
          words.forEach(function (w) {
            if (!w) return;
            if (/^\s+$/.test(w)) {
              cur += w;
              return;
            }
            var trial = cur + w;
            if (cur.replace(/\s+$/, "").length && measureLine(trial) > maxPx) {
              flush();
              if (measureLine(w) > maxPx) hardBreak(w);
              else cur = w;
            } else {
              cur = trial;
              if (measureLine(cur) > maxPx) {
                var keep = cur;
                cur = "";
                hardBreak(keep);
              }
            }
          });
          flush();
          return out.length ? out : [String(text)];
        }
        // Vertical = one character per line (stacked), not rotated writing-mode
        var lines;
        if (isVertical) {
          lines = Array.from(String(sample).replace(/\s+/g, "")).filter(function (ch) {
            return ch.length;
          });
          if (!lines.length) lines = [String(sample)];
        } else {
          lines = wrapSample(sample, boxPxW);
        }
        var maxLines = el.max_lines > 0 ? el.max_lines : 0;
        if (maxLines > 0 && lines.length > maxLines && el.text_overflow !== "expand") {
          lines = lines.slice(0, maxLines);
        }
        var baseW = drawW;
        var baseH = drawH;
        var sizeToContent = !!el.size_to_content;
        var isExpand = el.text_overflow === "expand";
        // expand: zone may grow down (or sideways if vertical) to canvas limit
        if (isExpand) {
          var lineCount = Math.max(1, lines.length);
          var lhMul = Number(el.line_height) > 0 ? Number(el.line_height) : 1.25;
          var linePct = ((previewPx * lhMul) / Math.max(1, isVertical ? canvasW : canvasH)) * 100;
          var needed = lineCount * linePct + 4;
          if (isVertical) {
            drawW = Math.min(100 - left, Math.max(baseW, needed));
          } else {
            drawH = Math.min(100 - top, Math.max(baseH, needed));
          }
        }
        // Zone geometry always = authored box (or expanded). Dashed outline shows the zone.
        zone.style.width = drawW + "%";
        zone.style.height = drawH + "%";
        zone.dataset.index = String(idx);
        zone.title =
          (el.role || type) +
          " · text — " +
          (sizeToContent ? "border hugs text" : "border = full zone") +
          (isExpand ? " · expand" : " · wrap") +
          " — drag move, handles resize";
        zone.classList.add(isExpand ? "is-expand" : "is-wrap");
        zone.classList.add(sizeToContent ? "is-size-content" : "is-fill-zone");
        // Zone never clips padding (padding may stick out). Text clip is on the text shell.
        zone.style.overflow = "visible";
        zone.style.display = "block";

        // Ghost of original box when expand grew the zone
        if (isExpand && (drawH > baseH + 0.4 || drawW > baseW + 0.4)) {
          var ghost = document.createElement("div");
          ghost.className = "emis-layout-canvas__ghost";
          ghost.style.left = "0";
          ghost.style.top = "0";
          ghost.style.width = (baseW / drawW) * 100 + "%";
          ghost.style.height = (baseH / drawH) * 100 + "%";
          ghost.title = "Original box before expand";
          zone.appendChild(ghost);
        }
        // Mode badge
        var badge = document.createElement("span");
        badge.className = "emis-layout-canvas__badge" + (isExpand ? "" : " is-wrap-badge");
        badge.textContent = (sizeToContent ? "content" : "zone") + " · " + (isExpand ? "expand" : "wrap");
        zone.appendChild(badge);

        var previewScale = previewPx / Math.max(8, fontPx);
        var bgPad = Math.max(0, Number(el.bg_padding) || 0);
        var bgPadPx = bgPad * Math.max(0.35, previewScale);
        var ha = el.h_align || "left";
        var va = el.v_align || "top";

        // Content frame: solid border matching final image box (zone OR hugged text).
        var frame = document.createElement("div");
        frame.className = "emis-layout-canvas__frame";

        // Background — padding expands OUTSIDE the frame (may leave the zone).
        if (el.bg) {
          var bgLayer = document.createElement("div");
          bgLayer.className = "emis-layout-canvas__bg";
          var _stBg = layoutZonePreviewStyle(el);
          var bg = _stBg.bg_color || "#000000";
          var bop = el.bg_opacity != null ? Number(el.bg_opacity) : 55;
          if (/^#[0-9a-fA-F]{6}$/.test(bg)) {
            var r = parseInt(bg.slice(1, 3), 16);
            var g = parseInt(bg.slice(3, 5), 16);
            var b = parseInt(bg.slice(5, 7), 16);
            bgLayer.style.background = "rgba(" + r + "," + g + "," + b + "," + bop / 100 + ")";
          } else {
            bgLayer.style.background = bg;
            bgLayer.style.opacity = String(bop / 100);
          }
          var rad = Math.max(0, Number(el.bg_radius) || 0);
          if (rad > 0) bgLayer.style.borderRadius = rad * Math.max(0.35, previewScale) + "px";
          // padding expands outside content/frame
          bgLayer.style.left = -bgPadPx + "px";
          bgLayer.style.top = -bgPadPx + "px";
          bgLayer.style.right = -bgPadPx + "px";
          bgLayer.style.bottom = -bgPadPx + "px";
          var bgRot = Number(el.bg_rotation) || 0;
          if (bgRot) {
            bgLayer.style.transform = "rotate(" + bgRot + "deg)";
            bgLayer.style.transformOrigin = "center center";
          }
          frame.appendChild(bgLayer);
        }

        // Text shell: always clip horizontally so preview matches server zone bounds.
        // Expand grows zone height; it must not let glyphs spill past zone width.
        var textShell = document.createElement("div");
        textShell.className = "emis-layout-canvas__text-shell is-clip";

        var label = document.createElement("span");
        label.className = "emis-layout-canvas__label" + (isVertical ? " is-stacked" : "");
        label.textContent = lines.join("\n");
        var st = layoutZonePreviewStyle(el);
        // Fill opacity on color only (never label.style.opacity — that would also dim stroke).
        var fillOp = Math.max(0, Math.min(100, el.opacity != null ? Number(el.opacity) : 100)) / 100;
        var fillCol = st.color || "#ffffff";
        if (fillOp < 0.999 && /^#([0-9a-fA-F]{6})$/.test(fillCol)) {
          var fh = fillCol.slice(1);
          label.style.color = "rgba(" + parseInt(fh.slice(0, 2), 16) + "," + parseInt(fh.slice(2, 4), 16) + "," + parseInt(fh.slice(4, 6), 16) + "," + fillOp + ")";
        } else {
          label.style.color = fillCol;
          if (fillOp < 0.999) label.style.opacity = String(fillOp);
          else label.style.opacity = "1";
        }
        if (fillOp >= 0.999) label.style.opacity = "1";
        label.style.fontSize = previewPx + "px";
        if (el.bold) label.style.fontWeight = "700";
        if (el.italic) label.style.fontStyle = "italic";
        label.style.textDecoration = el.underline ? "underline" : "none";
        var fontKey = el.font || "sans";
        if (fontKey === "custom" && el.font_custom) {
          var loadedFam = customFontFamily(el.font_custom);
          label.style.fontFamily = (loadedFam ? '"' + loadedFam + '", ' : "") + "system-ui, -apple-system, 'Segoe UI', sans-serif";
        } else if (fontKey.indexOf("serif") >= 0) {
          label.style.fontFamily = "Georgia, 'Times New Roman', serif";
        } else if (fontKey.indexOf("mono") >= 0) {
          label.style.fontFamily = "ui-monospace, Consolas, monospace";
        } else {
          label.style.fontFamily = "system-ui, -apple-system, 'Segoe UI', sans-serif";
        }
        var strokePx = Math.max(0, Number(st.stroke) || 0);
        var strokeCol = st.stroke_color || "#000000";
        var strokeOp = Math.max(0, Math.min(100, Number(st.stroke_opacity) != null && !isNaN(Number(st.stroke_opacity)) ? Number(st.stroke_opacity) : 100)) / 100;
        var strokeShadows = [];
        var dropShadows = [];
        // webkitTextStroke ignores alpha — outline via text-shadow on a dedicated underlay.
        label.style.webkitTextStroke = "0 transparent";
        function emisHexRgba(hex, a) {
          if (/^#([0-9a-fA-F]{6})$/.test(hex)) {
            var hh = hex.slice(1);
            return "rgba(" + parseInt(hh.slice(0, 2), 16) + "," + parseInt(hh.slice(2, 4), 16) + "," + parseInt(hh.slice(4, 6), 16) + "," + a + ")";
          }
          if (/^#([0-9a-fA-F]{3})$/.test(hex)) {
            var h3 = hex.slice(1);
            return "rgba(" + parseInt(h3[0] + h3[0], 16) + "," + parseInt(h3[1] + h3[1], 16) + "," + parseInt(h3[2] + h3[2], 16) + "," + a + ")";
          }
          return hex;
        }
        if (strokePx > 0 && strokeOp > 0) {
          var sw = Math.max(0.6, strokePx * Math.max(0.35, previewScale));
          var strokeCss = emisHexRgba(strokeCol, strokeOp);
          var steps = Math.max(1, Math.ceil(sw));
          for (var rad = 1; rad <= steps; rad++) {
            var rr = (sw * rad) / steps;
            [[-1, 0], [1, 0], [0, -1], [0, 1], [-1, -1], [1, -1], [-1, 1], [1, 1]].forEach(function (d) {
              strokeShadows.push((d[0] * rr).toFixed(2) + "px " + (d[1] * rr).toFixed(2) + "px 0 " + strokeCss);
            });
          }
        }
        var sh = Math.max(0, Number(st.shadow) || 0);
        if (sh > 0) {
          var ang = ((Number(st.shadow_angle) || 135) * Math.PI) / 180;
          var dist = Math.max(0, Number(st.shadow_offset) != null ? Number(st.shadow_offset) : 4) * Math.max(0.35, previewScale);
          var blur = Math.max(0, Number(st.shadow_blur) || 0) * Math.max(0.35, previewScale);
          var ox = Math.cos(ang) * dist;
          var oy = Math.sin(ang) * dist;
          var alpha = (sh / 100) * 0.65 * fillOp;
          dropShadows.push(ox.toFixed(1) + "px " + oy.toFixed(1) + "px " + blur.toFixed(1) + "px rgba(0,0,0," + alpha.toFixed(3) + ")");
        }
        label.style.position = "relative";
        label.style.zIndex = "1";
        if (dropShadows.length) label.style.textShadow = dropShadows.join(", ");
        else label.style.textShadow = "none";
        // strokeShadows kept for underlay after final typography styles
        var ls = Number(el.letter_spacing);
        if (!isNaN(ls) && ls !== 0) label.style.letterSpacing = ls * Math.max(0.35, previewScale) + "px";
        else label.style.letterSpacing = "";
        var lh = Number(el.line_height);
        if (!isNaN(lh) && lh > 0) label.style.lineHeight = String(lh);
        else label.style.lineHeight = "1.25";
        label.style.textAlign = ha === "center" ? "center" : ha === "right" ? "right" : "left";
        var rot = Number(el.rotation) || 0;
        if (rot) {
          label.style.transform = "rotate(" + rot + "deg)";
          label.style.transformOrigin = "center center";
        }

        if (strokeShadows && strokeShadows.length) {
          var strokeLab = document.createElement("div");
          strokeLab.className = "emis-layout-canvas__stroke";
          strokeLab.textContent = label.textContent;
          strokeLab.setAttribute("aria-hidden", "true");
          strokeLab.style.cssText = label.style.cssText;
          strokeLab.style.position = "absolute";
          strokeLab.style.left = "0";
          strokeLab.style.top = "0";
          strokeLab.style.width = "100%";
          strokeLab.style.height = "100%";
          strokeLab.style.margin = "0";
          strokeLab.style.padding = label.style.padding || "0";
          strokeLab.style.color = "transparent";
          strokeLab.style.webkitTextFillColor = "transparent";
          strokeLab.style.opacity = "1";
          strokeLab.style.textShadow = strokeShadows.join(", ");
          strokeLab.style.pointerEvents = "none";
          strokeLab.style.zIndex = "0";
          textShell.style.position = "relative";
          textShell.appendChild(strokeLab);
        }
        textShell.appendChild(label);
        frame.appendChild(textShell);
        zone.appendChild(frame);

        // size_to_content ON → frame hugs text (after layout); OFF → frame fills zone
        if (sizeToContent) {
          frame.classList.add("is-hug");
          // position frame inside zone by h/v align
          frame.style.position = "absolute";
          if (ha === "center") {
            frame.style.left = "50%";
            frame.style.transform = "translateX(-50%)";
          } else if (ha === "right") {
            frame.style.right = "0";
            frame.style.left = "auto";
          } else {
            frame.style.left = "0";
          }
          // When content is taller than the zone (expand growth lag / mismatch), pin to top —
          // middle/bottom would push glyphs above the image edge (canvas has margin, output does not).
          var pinTop = isExpand || va === "top";
          if (!pinTop && va === "middle") {
            frame.style.top = "50%";
            frame.style.transform =
              (frame.style.transform ? frame.style.transform + " " : "") + "translateY(-50%)";
          } else if (!pinTop && va === "bottom") {
            frame.style.bottom = "0";
            frame.style.top = "auto";
          } else {
            frame.style.top = "0";
          }
          // hug: width/height from text; white-space so width shrinks
          label.style.whiteSpace = isVertical ? "pre" : "pre-wrap";
          label.style.width = "auto";
          label.style.height = "auto";
          textShell.style.width = "auto";
          textShell.style.height = "auto";
          frame.style.width = "max-content";
          frame.style.height = "max-content";
          frame.style.maxWidth = "100%";
          // wrap still limits text to zone width
          if (!isExpand) {
            frame.style.maxWidth = "100%";
            textShell.style.maxWidth = "100%";
            label.style.maxWidth = "100%";
          }
        } else {
          frame.classList.add("is-fill");
          frame.style.position = "absolute";
          frame.style.left = "0";
          frame.style.top = "0";
          frame.style.right = "0";
          frame.style.bottom = "0";
          textShell.style.width = "100%";
          textShell.style.height = "100%";
          textShell.style.display = "flex";
          textShell.style.flexDirection = "column";
          textShell.style.alignItems = ha === "center" ? "center" : ha === "right" ? "flex-end" : "flex-start";
          textShell.style.justifyContent = va === "middle" ? "center" : va === "bottom" ? "flex-end" : "flex-start";
          label.style.width = "100%";
          label.style.whiteSpace = isVertical ? "pre" : "pre-wrap";
        }

      } else {
        zone.style.width = drawW + "%";
        zone.style.height = drawH + "%";
        zone.dataset.index = String(idx);
        zone.title = (el.role || type) + " · " + type + " — drag move, handles resize";
        // Image / image_set drop-shadow (was missing — only text had textShadow).
        var imgSh = Math.max(0, Number(el.shadow) || 0);
        if (imgSh > 0 && (type === "image" || type === "image_set")) {
          var iAng = ((Number(el.shadow_angle) || 135) * Math.PI) / 180;
          var iDist = Math.max(0, Number(el.shadow_offset) != null ? Number(el.shadow_offset) : 6);
          // Scale for preview size (canvas is smaller than final render).
          var iScale = 0.55;
          var iBlur = Math.max(0, Number(el.shadow_blur) != null ? Number(el.shadow_blur) : 8) * iScale;
          var iOx = Math.cos(iAng) * iDist * iScale;
          var iOy = Math.sin(iAng) * iDist * iScale;
          var iAlpha = Math.max(0.2, Math.min(0.9, (imgSh / 100) * 0.85));
          zone.style.boxShadow =
            iOx.toFixed(1) +
            "px " +
            iOy.toFixed(1) +
            "px " +
            iBlur.toFixed(1) +
            "px rgba(0,0,0," +
            iAlpha.toFixed(3) +
            ")";
        }
        var label = document.createElement("span");
        label.className = "emis-layout-canvas__label";
        if (isLayoutPlaceholderUrl(ph) && (type === "image" || type === "image_set")) {
          // Same role as text placeholder: show real content on canvas so placement is clear.
          zone.classList.add("has-preview-img");
          if (type === "image") {
            var prevImg = document.createElement("img");
            prevImg.className = "emis-layout-canvas__preview-img";
            prevImg.src = ph;
            prevImg.alt = el.label || el.role || "preview";
            prevImg.draggable = false;
            prevImg.addEventListener("error", function () {
              prevImg.style.display = "none";
              label.textContent = ph || el.label || el.role || type;
            });
            zone.appendChild(prevImg);
            label.textContent = "";
            label.classList.add("is-overlay-caption");
            label.textContent = el.label || el.role || "";
          } else {
            label.textContent = el.label || el.role || type;
          }
        } else {
          label.textContent = ph || el.label || el.role || type;
        }
        zone.appendChild(label);
      }
      if (type === "image_set") {
        var slotW = Number(el.slot_w) || 18;
        var slotH = Number(el.slot_h) || 18;
        var gap = Number(el.gap) || 2;
        var dir = el.direction || "row";
        var cols =
          dir === "grid"
            ? Math.max(1, Number(el.columns) || 4)
            : dir === "column"
            ? 1
            : Math.max(1, Math.floor((box.w + gap) / Math.max(0.1, slotW + gap)));
        var maxItems = Math.min(Number(el.max_items) || 8, 12);
        for (var i = 0; i < maxItems; i++) {
          var col = i % cols;
          var row = Math.floor(i / cols);
          var slot = document.createElement("div");
          slot.className = "emis-layout-canvas__slot";
          var sl = col * (slotW + gap);
          var st = row * (slotH + gap);
          if (dir === "column") {
            sl = 0;
            st = i * (slotH + gap);
          }
          slot.style.left = box.w > 0 ? (sl / box.w) * 100 + "%" : "0";
          slot.style.top = box.h > 0 ? (st / box.h) * 100 + "%" : "0";
          slot.style.width = box.w > 0 ? (slotW / box.w) * 100 + "%" : "20%";
          slot.style.height = box.h > 0 ? (slotH / box.h) * 100 + "%" : "40%";
          if (isLayoutPlaceholderUrl(ph)) {
            var slotImg = document.createElement("img");
            slotImg.className = "emis-layout-canvas__preview-img";
            slotImg.src = ph;
            slotImg.alt = "slot";
            slotImg.draggable = false;
            slot.appendChild(slotImg);
          }
          zone.appendChild(slot);
        }
      }
      if (idx === layoutSelected) {
        ["se", "e", "s"].forEach(function (h) {
          var handle = document.createElement("span");
          handle.className = "emis-layout-canvas__handle emis-layout-canvas__handle--" + h;
          handle.title = "Resize " + h.toUpperCase();
          handle.addEventListener("mousedown", function (ev) {
            startLayoutDrag(ev, idx, "resize-" + h, left, top, box);
          });
          zone.appendChild(handle);
        });
      }
      zone.addEventListener("mousedown", function (ev) {
        if (ev.target && ev.target.classList && ev.target.classList.contains("emis-layout-canvas__handle")) {
          return;
        }
        startLayoutDrag(ev, idx, "move", left, top, box);
      });
      canvas.appendChild(zone);
    });
  }

  function onLayoutCanvasMove(ev) {
    if (!layoutDrag) return;
    var el = layoutElements[layoutDrag.index];
    if (!el) return;
    var dx = ((ev.clientX - layoutDrag.startX) / layoutDrag.rectW) * 100;
    var dy = ((ev.clientY - layoutDrag.startY) / layoutDrag.rectH) * 100;
    var mode = layoutDrag.mode || "move";
    if (mode === "move") {
      // Allow moving past canvas edges in all directions (negative / >100 %).
      var nl = layoutDrag.origLeft + dx;
      var nt = layoutDrag.origTop + dy;
      el.left = Math.round(nl * 10) / 10;
      el.top = Math.round(nt * 10) / 10;
      if ($("emis-lz-left")) $("emis-lz-left").value = el.left;
      if ($("emis-lz-top")) $("emis-lz-top").value = el.top;
    } else {
      var nw = layoutDrag.origW;
      var nh = layoutDrag.origH;
      if (mode === "resize-e" || mode === "resize-se") {
        nw = Math.max(2, Math.min(100 - layoutDrag.origLeft, layoutDrag.origW + dx));
      }
      if (mode === "resize-s" || mode === "resize-se") {
        nh = Math.max(2, Math.min(100 - layoutDrag.origTop, layoutDrag.origH + dy));
      }
      el.box_w = Math.round(nw * 10) / 10;
      el.box_h = Math.round(nh * 10) / 10;
      if ($("emis-lz-box-w")) $("emis-lz-box-w").value = el.box_w;
      if ($("emis-lz-box-h")) $("emis-lz-box-h").value = el.box_h;
    }
    layoutElements[layoutDrag.index] = el;
    syncLayoutJsonFromState();
    renderLayoutCanvas();
  }

  function onLayoutCanvasUp() {
    if (!layoutDrag) return;
    var drag = layoutDrag;
    layoutDrag = null;
    renderLayoutZoneForm();
    var el = layoutElements[drag.index];
    var moved = false;
    if (el) {
      if (drag.mode === "move") {
        moved = el.left !== drag.origLeft || el.top !== drag.origTop;
      } else {
        moved = el.box_w !== drag.origW || el.box_h !== drag.origH;
      }
    }
    if (moved) pushLayoutHistory();
  }

  function slugifyLayoutName(name) {
    return String(name || "")
      .toLowerCase()
      .trim()
      .replace(/[^a-z0-9]+/g, "-")
      .replace(/^-+|-+$/g, "")
      .slice(0, 64);
  }

  var layoutSlugManual = false;

  function fillLayoutEditor(p) {
    clearLayoutPresetDirty();
    p = p || {};
    if (p.id) rememberLayoutPreset(p.id);
    layoutSlugManual = !!(p.id);
    $("emis-layout-id").value = p.id || "";
    $("emis-layout-name").value = p.name || "";
    $("emis-layout-aspect").value = p.aspect || "*";
    $("emis-layout-kind").value = p.kind === "adaptive" ? "adaptive" : "fixed";
    $("emis-layout-default-aspect").checked = !!p.is_default_for_aspect;
    $("emis-layout-default-global").checked = !!p.is_global_default;
    var els = Array.isArray(p.elements) ? p.elements : [];
    var sel = els.length ? 0 : -1;
    // Baseline for Reset = last saved / loaded server preset (not local undo stack).
    captureLayoutSavedSnapshot(p);
    // restore per-preset undo stack from localStorage (survives reload)
    loadLayoutHistoryForKey(p.id || "", els, sel);
    // If local undo stack rehydrated a different state than the saved preset, mark dirty
    // so Reset becomes available.
    try {
      if (
        layoutSavedSnapshot &&
        JSON.stringify(layoutElements) !== JSON.stringify(layoutSavedSnapshot.elements)
      ) {
        markLayoutPresetDirty(true);
      }
    } catch (e) {}
  }

  function bindLayoutPage() {
    if (!$("emis-layout-list")) return;
    if ($("emis-layout-name")) {
      $("emis-layout-name").addEventListener("input", function () {
        if (layoutSlugManual) return;
        var idNode = $("emis-layout-id");
        if (!idNode) return;
        idNode.value = slugifyLayoutName($("emis-layout-name").value);
      });
    }
    if ($("emis-layout-id")) {
      $("emis-layout-id").addEventListener("input", function () {
        layoutSlugManual = $("emis-layout-id").value.trim() !== "";
        var nextKey = layoutHistoryStoreKey($("emis-layout-id").value);
        if (nextKey !== layoutHistoryKey) {
          var map = readLayoutHistoryStore();
          if (layoutHistoryKey && map[layoutHistoryKey]) {
            map[nextKey] = map[layoutHistoryKey];
            if (layoutHistoryKey === "_draft" || layoutHistoryKey !== nextKey) {
              // keep old draft only if still draft; otherwise leave both briefly
            }
          }
          layoutHistoryKey = nextKey;
          persistLayoutHistory();
        }
      });
    }
    on("emis-layout-refresh", "click", function () {
      loadLayoutPresets();
    });
    on("emis-layout-new", "click", function () {
      fillLayoutEditor({
        id: "",
        name: "New preset",
        aspect: "1:1",
        kind: "fixed",
        elements: [
          layoutDefaultElement("text"),
          layoutDefaultElement("image_set"),
          Object.assign(layoutDefaultElement("text"), {
            role: "cta",
            label: "CTA",
            placeholder: "Save / CTA",
            left: 4,
            top: 92,
            size: 18,
            box_w: 40,
            box_h: 6,
          }),
        ],
      });
      layoutSlugManual = false;
      if ($("emis-layout-id")) $("emis-layout-id").value = slugifyLayoutName("New preset");
    });
    on("emis-layout-duplicate", "click", function () {
      if (layoutSelected >= 0 && typeof readLayoutZoneFormIntoState === "function") {
        try { readLayoutZoneFormIntoState(); } catch (e) {}
      }
      var nameVal = $("emis-layout-name") ? ($("emis-layout-name").value || "").trim() : "";
      var idVal = $("emis-layout-id") ? ($("emis-layout-id").value || "").trim() : "";
      var baseName = nameVal || idVal || "Preset";
      var copyName = baseName.replace(/\s*\(copy(?:\s*\d+)?\)\s*$/i, "") + " (copy)";
      var copyId = slugifyLayoutName(copyName);
      // Avoid clobbering an existing id in the current catalog.
      var used = {};
      (layoutPresetsFull || []).forEach(function (p) {
        if (p && p.id) used[String(p.id)] = true;
      });
      (layoutPresets || []).forEach(function (p) {
        if (p && p.id) used[String(p.id)] = true;
      });
      var n = 2;
      var tryId = copyId;
      while (used[tryId]) {
        tryId = copyId + "-" + n;
        n += 1;
      }
      copyId = tryId;
      var els;
      try {
        els = JSON.parse(JSON.stringify(layoutElements || []));
      } catch (e) {
        els = cloneLayoutElements(layoutElements);
      }
      fillLayoutEditor({
        id: copyId,
        name: copyName,
        aspect: $("emis-layout-aspect") ? $("emis-layout-aspect").value : "1:1",
        kind: $("emis-layout-kind") ? $("emis-layout-kind").value : "fixed",
        is_default_for_aspect: false,
        is_global_default: false,
        elements: els,
      });
      layoutSlugManual = true;
      if ($("emis-layout-id")) $("emis-layout-id").value = copyId;
      markLayoutPresetDirty(true);
      status("Duplicated as \"" + copyName + "\" — save to keep it", "ok");
    });
    on("emis-layout-add-text", "click", function () {
      layoutElements.push(layoutDefaultElement("text"));
      setLayoutElements(layoutElements, layoutElements.length - 1);
      pushLayoutHistory();
    });
    on("emis-layout-add-image", "click", function () {
      layoutElements.push(layoutDefaultElement("image"));
      setLayoutElements(layoutElements, layoutElements.length - 1);
      pushLayoutHistory();
    });
    on("emis-layout-add-set", "click", function () {
      layoutElements.push(layoutDefaultElement("image_set"));
      setLayoutElements(layoutElements, layoutElements.length - 1);
      pushLayoutHistory();
    });
    on("emis-layout-zone-dup", "click", function () {
      if (layoutSelected < 0 || !layoutElements[layoutSelected]) return;
      var copy;
      try {
        copy = JSON.parse(JSON.stringify(layoutElements[layoutSelected]));
      } catch (e) {
        copy = Object.assign({}, layoutElements[layoutSelected]);
      }
      copy.left = Math.min(90, (Number(copy.left) || 0) + 3);
      copy.top = Math.min(90, (Number(copy.top) || 0) + 3);
      if (copy.id) delete copy.id;
      layoutElements.splice(layoutSelected + 1, 0, copy);
      setLayoutElements(layoutElements, layoutSelected + 1);
      pushLayoutHistory();
    });
    on("emis-layout-zone-copy", "click", function () {
      if (layoutSelected < 0 || !layoutElements[layoutSelected]) {
        status("Select a zone to copy", "err");
        return;
      }
      try {
        layoutElementClipboard = JSON.parse(JSON.stringify(layoutElements[layoutSelected]));
      } catch (e) {
        layoutElementClipboard = Object.assign({}, layoutElements[layoutSelected]);
      }
      if (layoutElementClipboard && layoutElementClipboard.id) delete layoutElementClipboard.id;
      var role = (layoutElementClipboard && (layoutElementClipboard.role || layoutElementClipboard.type)) || "zone";
      status("Copied zone \"" + role + "\" — open another preset and paste", "ok");
      try {
        if (navigator.clipboard && navigator.clipboard.writeText) {
          navigator.clipboard.writeText(JSON.stringify(layoutElementClipboard)).catch(function () {});
        }
      } catch (e2) {}
    });
    on("emis-layout-zone-paste", "click", function () {
      function pasteZone(src) {
        if (!src || typeof src !== "object") {
          status("Clipboard is empty — copy a zone first", "err");
          return;
        }
        var copy;
        try {
          copy = JSON.parse(JSON.stringify(src));
        } catch (e) {
          copy = Object.assign({}, src);
        }
        if (copy.id) delete copy.id;
        copy.left = Math.min(90, (Number(copy.left) || 0) + 3);
        copy.top = Math.min(90, (Number(copy.top) || 0) + 3);
        layoutElements.push(copy);
        setLayoutElements(layoutElements, layoutElements.length - 1);
        pushLayoutHistory();
        markLayoutPresetDirty(true);
        status("Pasted zone into this preset", "ok");
      }
      if (layoutElementClipboard) {
        pasteZone(layoutElementClipboard);
        return;
      }
      // Fallback: system clipboard JSON (cross-tab / after reload)
      if (navigator.clipboard && navigator.clipboard.readText) {
        navigator.clipboard
          .readText()
          .then(function (raw) {
            try {
              var parsed = JSON.parse(raw);
              if (parsed && typeof parsed === "object" && (parsed.type || parsed.role)) {
                layoutElementClipboard = parsed;
                pasteZone(parsed);
              } else {
                status("Clipboard is empty — copy a zone first", "err");
              }
            } catch (e) {
              status("Clipboard is empty — copy a zone first", "err");
            }
          })
          .catch(function () {
            status("Clipboard is empty — copy a zone first", "err");
          });
      } else {
        status("Clipboard is empty — copy a zone first", "err");
      }
    });
    on("emis-layout-zone-delete", "click", function () {
      deleteSelectedLayoutZone();
    });
    [
      "emis-lz-role",
      "emis-lz-role-custom",
      "emis-lz-type",
      "emis-lz-label",
      "emis-lz-placeholder",
      "emis-lz-left",
      "emis-lz-top",
      "emis-lz-box-w",
      "emis-lz-box-h",
      "emis-lz-active",
      "emis-lz-float-pos",
      "emis-lz-float-x-min",
      "emis-lz-float-x-max",
      "emis-lz-float-y-min",
      "emis-lz-float-y-max",
      "emis-lz-size",
      "emis-lz-color",
      "emis-lz-color-alt",
      "emis-lz-adaptive-color",
      "emis-lz-auto-alt",
      "emis-lz-bg-color-alt",
      "emis-lz-font",
      "emis-lz-font-custom",
      "emis-lz-bold",
      "emis-lz-italic",
      "emis-lz-underline",
      "emis-lz-opacity",
      "emis-lz-stroke",
      "emis-lz-stroke-color",
      "emis-lz-stroke-opacity",
      "emis-lz-stroke-alt",
      "emis-lz-stroke-color-alt",
      "emis-lz-stroke-opacity-alt",
      "emis-lz-rotation",
      "emis-lz-apply-rot-bg",
      "emis-lz-shadow",
      "emis-lz-shadow-angle",
      "emis-lz-shadow-blur",
      "emis-lz-shadow-offset",
      "emis-lz-shadow-alt",
      "emis-lz-shadow-angle-alt",
      "emis-lz-shadow-blur-alt",
      "emis-lz-shadow-offset-alt",
      "emis-lz-bg",
      "emis-lz-bg-color",
      "emis-lz-bg-opacity",
      "emis-lz-bg-padding",
      "emis-lz-bg-radius",
      "emis-lz-bg-rotation",
      "emis-lz-text-direction",
      "emis-lz-text-overflow",
      "emis-lz-size-to-content",
      "emis-lz-h-align",
      "emis-lz-v-align",
      "emis-lz-letter-spacing",
      "emis-lz-line-height",
      "emis-lz-max-chars",
      "emis-lz-max-lines",
      "emis-lz-img-opacity",
      "emis-lz-img-shape",
      "emis-lz-img-radius",
      "emis-lz-img-scale",
      "emis-lz-img-rotation",
      "emis-lz-img-shadow",
      "emis-lz-img-shadow-angle",
      "emis-lz-img-shadow-blur",
      "emis-lz-img-shadow-offset",
      "emis-lz-img-h-align",
      "emis-lz-img-v-align",
      "emis-lz-slot-w",
      "emis-lz-slot-h",
      "emis-lz-gap",
      "emis-lz-direction",
      "emis-lz-columns",
      "emis-lz-max-items",
      "emis-lz-wrap",
      "emis-lz-order",
    ].forEach(function (id) {
      var node = $(id);
      if (!node) return;
      var ev = node.type === "checkbox" || node.tagName === "SELECT" ? "change" : "input";
      node.addEventListener(ev, function () {
        if (layoutFormSyncing || layoutHistoryLock) return;
        if (id === "emis-lz-role") {
          $("emis-lz-role-custom-wrap").hidden = $("emis-lz-role").value !== "custom";
        }
        if (id === "emis-lz-type") {
          readLayoutZoneFormIntoState();
          renderLayoutZoneForm();
          pushLayoutHistory();
          return;
        }
        // Font ↔ custom file: same contract as MCP (custom file only when font === "custom").
        if (id === "emis-lz-font") {
          // User chose mono/sans/… — do not keep a stale custom file (would look selected after re-open).
          if ($("emis-lz-font") && $("emis-lz-font").value !== "custom" && $("emis-lz-font-custom")) {
            $("emis-lz-font-custom").value = "";
          }
        }
        if (id === "emis-lz-font-custom") {
          var fc = $("emis-lz-font-custom");
          // Only promote to custom when the user actively picks a custom file.
          if (fc && fc.value && $("emis-lz-font") && $("emis-lz-font").value !== "custom") {
            $("emis-lz-font").value = "custom";
          }
        }
        if (id === "emis-lz-font" || id === "emis-lz-font-custom") {
          syncFontCustomVisibility();
        }
        readLayoutZoneFormIntoState();
        updateLayoutZoneConditionalFields(layoutElements[layoutSelected]);
        // Any zone field can affect canvas preview (stroke, shadow, bg, fonts…)
        renderLayoutCanvas();
        pushLayoutHistory();
      });
    });
    on("emis-layout-save", "click", function () {
      if (layoutSelected >= 0) readLayoutZoneFormIntoState();
      var nameVal = $("emis-layout-name").value || "";
      var idVal = ($("emis-layout-id").value || "").trim();
      if (!idVal) {
        idVal = slugifyLayoutName(nameVal) || "preset";
        $("emis-layout-id").value = idVal;
      }
      status("Saving preset…", "wait");
      request("layout-presets", "POST", {
        preset: {
          id: idVal,
          name: nameVal,
          aspect: $("emis-layout-aspect").value,
          kind: $("emis-layout-kind").value,
          is_default_for_aspect: $("emis-layout-default-aspect").checked,
          is_global_default: $("emis-layout-default-global").checked,
          elements: layoutElements,
        },
      })
        .then(function (res) {
          status(res.message || "Preset saved", "ok");
          // Drop local undo stack for this preset so fillLayoutEditor does not
          // rehydrate pre-save frames and re-mark "Unsaved changes".
          try {
            var map = readLayoutHistoryStore();
            var key = layoutHistoryStoreKey(idVal);
            if (map && key && map[key]) {
              delete map[key];
              writeLayoutHistoryStore(map);
            }
          } catch (e) {}
          if (res.preset) {
            upsertFullPreset(res.preset);
            fillLayoutEditor(res.preset);
          } else {
            captureLayoutSavedSnapshot(null);
            resetLayoutHistory();
          }
          clearLayoutPresetDirty();
          loadLayoutPresets();
        })
        .catch(function (err) {
          status(err.message, "err");
        });
    });
    on("emis-layout-reset", "click", function () {
      if (!layoutSavedSnapshot) {
        status("Nothing to reset — open or save a preset first", "err");
        return;
      }
      if (!layoutPresetDirty) {
        status("No changes since last save", "ok");
        return;
      }
      if (!window.confirm("Reset to last saved version? Unsaved edits will be discarded.")) return;
      restoreLayoutSavedSnapshot();
    });
    on("emis-layout-delete", "click", function () {
      const id = $("emis-layout-id").value;
      if (!id) {
        status("Nothing to delete", "err");
        return;
      }
      if (!window.confirm("Delete preset " + id + "?")) return;
      request("layout-presets/delete", "POST", { id: id })
        .then(function () {
          status("Deleted", "ok");
          rememberLayoutPreset("");
          fillLayoutEditor({});
          loadLayoutPresets();
        })
        .catch(function (err) {
          status(err.message, "err");
        });
    });

    function downloadLayoutJson(filename, payload) {
      var blob = new Blob([JSON.stringify(payload, null, 2)], { type: "application/json;charset=utf-8" });
      var url = URL.createObjectURL(blob);
      var a = document.createElement("a");
      a.href = url;
      a.download = filename;
      document.body.appendChild(a);
      a.click();
      setTimeout(function () {
        URL.revokeObjectURL(url);
        a.remove();
      }, 500);
    }

    function layoutExportEnvelope(presets) {
      return {
        format: "easy-mcp-image-studio-layout-presets",
        version: 1,
        exported_at: new Date().toISOString(),
        plugin_version: (window.emisAdmin && emisAdmin.version) || "",
        presets: presets || [],
      };
    }

    function currentEditorPresetForExport() {
      if (layoutSelected >= 0 && typeof readLayoutZoneFormIntoState === "function") {
        try { readLayoutZoneFormIntoState(); } catch (e) {}
      }
      var nameVal = $("emis-layout-name") ? $("emis-layout-name").value || "" : "";
      var idVal = $("emis-layout-id") ? ($("emis-layout-id").value || "").trim() : "";
      if (!idVal) idVal = (typeof slugifyLayoutName === "function" ? slugifyLayoutName(nameVal) : "") || "preset";
      return {
        id: idVal,
        name: nameVal || idVal,
        aspect: $("emis-layout-aspect") ? $("emis-layout-aspect").value : "*",
        kind: $("emis-layout-kind") ? $("emis-layout-kind").value : "fixed",
        is_default_for_aspect: $("emis-layout-default-aspect") ? $("emis-layout-default-aspect").checked : false,
        is_global_default: $("emis-layout-default-global") ? $("emis-layout-default-global").checked : false,
        elements: Array.isArray(layoutElements) ? layoutElements : [],
      };
    }

    on("emis-layout-export-all", "click", function () {
      status("Preparing export…", "wait");
      request("layout-presets")
        .then(function (res) {
          var list = (res && res.presets) || layoutPresetsFull || [];
          if (!list.length) {
            status("No presets to export", "err");
            return;
          }
          var stamp = new Date().toISOString().slice(0, 10);
          downloadLayoutJson("emis-layout-presets-" + stamp + ".json", layoutExportEnvelope(list));
          status("Exported " + list.length + " preset(s)", "ok");
        })
        .catch(function (err) {
          status(err.message || "Export failed", "err");
        });
    });

    on("emis-layout-export-one", "click", function () {
      var preset = currentEditorPresetForExport();
      if (!preset.id) {
        status("Open or name a preset first", "err");
        return;
      }
      downloadLayoutJson("emis-layout-preset-" + preset.id + ".json", layoutExportEnvelope([preset]));
      status("Exported «" + (preset.name || preset.id) + "»", "ok");
    });

    on("emis-layout-import", "click", function () {
      var inp = $("emis-layout-import-file");
      if (inp) inp.click();
    });

    on("emis-layout-import-file", "change", function () {
      var inp = $("emis-layout-import-file");
      if (!inp || !inp.files || !inp.files[0]) return;
      var file = inp.files[0];
      inp.value = "";
      status("Reading " + file.name + "…", "wait");
      var reader = new FileReader();
      reader.onerror = function () {
        status("Could not read file", "err");
      };
      reader.onload = function () {
        var parsed;
        try {
          parsed = JSON.parse(String(reader.result || ""));
        } catch (e) {
          status("Invalid JSON file", "err");
          return;
        }
        var list = [];
        if (Array.isArray(parsed)) {
          list = parsed;
        } else if (parsed && Array.isArray(parsed.presets)) {
          list = parsed.presets;
        } else if (parsed && parsed.preset && typeof parsed.preset === "object") {
          list = [parsed.preset];
        } else if (parsed && parsed.id) {
          list = [parsed];
        }
        if (!list.length) {
          status("No presets found in file", "err");
          return;
        }
        var mode = "merge";
        var choice = window.prompt(
          "Import " + list.length + " preset(s).\n\nMode:\n  merge = overwrite same ids, keep others\n  skip = keep existing ids, only add new\n  replace = DELETE all current presets, then import\n\nType: merge | skip | replace",
          "merge"
        );
        if (choice === null) {
          status("Import cancelled", "ok");
          return;
        }
        choice = String(choice || "merge").toLowerCase().trim();
        if (choice === "replace" || choice === "skip" || choice === "merge") mode = choice;
        if (mode === "replace") {
          if (!window.confirm("Replace mode will DELETE every existing layout preset on this site, then import " + list.length + " from the file. Continue?")) {
            status("Import cancelled", "ok");
            return;
          }
        }
        status("Importing (" + mode + ")…", "wait");
        request("layout-presets/import", "POST", { mode: mode, presets: list })
          .then(function (res) {
            status(res.message || "Import done", "ok");
            if (res.presets) {
              layoutPresetsFull = res.presets;
              layoutPresets = (res.presets || []).map(function (p) {
                return {
                  id: p.id,
                  name: p.name,
                  aspect: p.aspect,
                  kind: p.kind,
                  is_default_for_aspect: p.is_default_for_aspect,
                  is_global_default: p.is_global_default,
                  elements: p.elements || [],
                };
              });
            }
            loadLayoutPresets();
          })
          .catch(function (err) {
            status(err.message || "Import failed", "err");
          });
      };
      reader.readAsText(file);
    });
    var elsTa = $("emis-layout-elements");
    if (elsTa) {
      elsTa.addEventListener("input", function () {
        if (layoutSyncingJson) return;
        try {
          var els = JSON.parse(elsTa.value || "[]");
          if (!Array.isArray(els)) return;
          layoutElements = els;
          if (layoutSelected >= layoutElements.length) layoutSelected = layoutElements.length - 1;
          renderLayoutZoneList();
          renderLayoutZoneForm();
          renderLayoutCanvas();
          pushLayoutHistory();
        } catch (e) {
          /* keep typing */
        }
      });
    }
    var aspectSel = $("emis-layout-aspect");
    if (aspectSel) {
      aspectSel.addEventListener("change", function () {
        renderLayoutCanvas();
      });
    }
    // Cycle canvas background so drop-shadows are visible against light/dark/checker hosts.
    (function bindCanvasBgToggle() {
      var btn = $("emis-layout-canvas-bg");
      var canvas = $("emis-layout-canvas");
      if (!btn || !canvas) return;
      var modes = [
        { id: "white", label: "BG: white", cls: "" },
        { id: "checker", label: "BG: checker", cls: "is-bg-checker" },
        { id: "dark", label: "BG: dark", cls: "is-bg-dark" },
        { id: "gray", label: "BG: gray", cls: "is-bg-gray" },
        { id: "photo", label: "BG: photo-ish", cls: "is-bg-photo" },
      ];
      var idx = 0;
      function apply() {
        var m = modes[idx];
        modes.forEach(function (x) {
          if (x.cls) canvas.classList.remove(x.cls);
        });
        if (m.cls) canvas.classList.add(m.cls);
        canvas.dataset.bg = m.id;
        btn.textContent = m.label;
      }
      btn.addEventListener("click", function () {
        idx = (idx + 1) % modes.length;
        apply();
      });
      apply();
    })();
    // Toggle primary vs alternate style pair on canvas (fill / plate / stroke / shadow).
    (function bindCanvasAltToggle() {
      var btn = $("emis-layout-canvas-alt");
      var canvas = $("emis-layout-canvas");
      if (!btn) return;
      function apply() {
        btn.textContent = layoutCanvasShowAlt ? "Style: alternate" : "Style: primary";
        btn.setAttribute("aria-pressed", layoutCanvasShowAlt ? "true" : "false");
        btn.classList.toggle("is-active", layoutCanvasShowAlt);
        if (canvas) {
          canvas.dataset.style = layoutCanvasShowAlt ? "alternate" : "primary";
          canvas.classList.toggle("is-style-alt", layoutCanvasShowAlt);
        }
        try {
          renderLayoutCanvas();
        } catch (e) {}
      }
      btn.addEventListener("click", function () {
        layoutCanvasShowAlt = !layoutCanvasShowAlt;
        apply();
      });
      apply();
    })();
    document.addEventListener("mousemove", onLayoutCanvasMove);
    document.addEventListener("mouseup", onLayoutCanvasUp);
    on("emis-layout-undo", "click", function () {
      layoutUndo();
    });
    on("emis-layout-redo", "click", function () {
      layoutRedo();
    });
    document.addEventListener("keydown", function (ev) {
      if (!$("emis-layout-list")) return;
      var t = ev.target;
      var tag = t && t.tagName ? t.tagName.toLowerCase() : "";
      var inField =
        tag === "input" ||
        tag === "textarea" ||
        tag === "select" ||
        (t && t.isContentEditable);
      var mod = ev.ctrlKey || ev.metaKey;
      if (mod && !ev.altKey) {
        var k = (ev.key || "").toLowerCase();
        if (k === "z" && !ev.shiftKey) {
          ev.preventDefault();
          layoutUndo();
          return;
        }
        if (k === "y" || (k === "z" && ev.shiftKey)) {
          ev.preventDefault();
          layoutRedo();
          return;
        }
      }
      if (inField) return;
      if (ev.key === "Backspace" || ev.key === "Delete") {
        if (layoutSelected < 0) return;
        ev.preventDefault();
        deleteSelectedLayoutZone();
      }
    });
    updateLayoutHistoryButtons();
  }

  function bind() {
    bindOverlayDeleteDelegation();
    hookNativeUploads();
    bindPipePrefs();
    bindLayoutPage();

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
      const provider = providerOf($("emis-gen-provider") ? $("emis-gen-provider").value : "");
      if (provider && provider.slug === "grok") {
        refreshSizePixels(provider);
      }
      savePrefs({
        generate_aspect: parseSizeId(genSize).aspect,
        generate_size: parseSizeId(genSize).aspect + "@" + currentGrokK(),
      }).catch(function () {});
    });
    on("emis-gen-pixels", "change", function () {
      const provider = providerOf($("emis-gen-provider") ? $("emis-gen-provider").value : "");
      if (provider && provider.slug === "replicate") {
        refreshSizePixels(provider);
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
      const payload = withCaptionOverlays({
        provider: provider,
        model: $("emis-gen-model").value,
        size: genSize,
        prompt: $("emis-gen-prompt").value,
        save_to_media: $("emis-gen-save").checked,
        strip_meta: flags.strip_meta,
        unify: flags.unify,
        rename_file: flags.rename_file,
        create_new_file: !!flags.create_new_file,
      }, flags);
      if (provider === "replicate") {
        payload.aspect_ratio = parseSizeId(genSize).aspect;
        payload.pixels = currentPixels();
        payload.size = payload.aspect_ratio + "@" + payload.pixels;
      }
      if (provider === "grok") {
        payload.size = parseSizeId(genSize).aspect + "@" + currentGrokK();
      }
      request("generate", "POST", payload)
        .then(function (res) {
          busy("emis-gen-result", false);
          spinBtn($("emis-gen-go"), false);
          status(res.message || "OK", "ok");
          renderMediaPreview($("emis-gen-result"), res);
          // create_new_file forces save on the server even if the checkbox was off.
          if ((payload.save_to_media || payload.create_new_file || res.saved) && $("emis-lib-grid")) {
            loadLibrary().catch(function () {});
          }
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
      form.append("create_new_file", flags.create_new_file ? "1" : "0");
      // Always send overlay lists so page checkbox wins (OFF → [] disables Settings text).
      form.append(
        "captions",
        JSON.stringify(flags.caption && Array.isArray(flags.captions) ? flags.captions : [])
      );
      form.append(
        "caption_images",
        JSON.stringify(flags.caption_image && Array.isArray(flags.caption_images) ? flags.caption_images : [])
      );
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
        pick_rename_file: $("emis-set-pick-rename") ? $("emis-set-pick-rename").checked : false,
        pick_create_new_file: $("emis-set-pick-create-new") ? $("emis-set-pick-create-new").checked : false,
        generate_strip_meta: $("emis-set-generate-strip").checked,
        generate_unify: $("emis-set-generate-unify").checked,
        generate_rename_file: $("emis-set-generate-rename") ? $("emis-set-generate-rename").checked : false,
        generate_create_new_file: $("emis-set-generate-create-new") ? $("emis-set-generate-create-new").checked : false,
        library_strip_meta: $("emis-set-library-strip").checked,
        library_unify: $("emis-set-library-unify").checked,
        library_rename_file: $("emis-set-library-rename") ? $("emis-set-library-rename").checked : false,
        library_create_new_file: $("emis-set-library-create-new") ? $("emis-set-library-create-new").checked : false,
        pipelines: {
          pick: readChannelPipeline("pick"),
          generate: readChannelPipeline("generate"),
          library: readChannelPipeline("library"),
        },
        history_limit: num("emis-set-history-limit", 50),
        stroke_native_max: num("emis-set-stroke-native-max", 11),
        stroke_thick_method: $("emis-set-stroke-thick-method")
          ? $("emis-set-stroke-thick-method").value
          : "native",
        debug: $("emis-set-debug").checked,
        credentials: credentials,
      })
        .then(function (res) {
          settings = res.settings || {};
          // Force page Pick/Generate/Library overlay lists to re-seed from saved pipelines.
          settings._emisForceSeed = true;
          // Refresh Settings channel lists/checkboxes from what was actually saved
          // (empty image list + caption_image false must stick in the UI).
          ["pick", "generate", "library"].forEach(function (ch) {
            var block = (settings.pipelines && settings.pipelines[ch]) || {};
            var el = $("emis-set-" + ch + "-create-new");
            if (el) {
              var v = block.create_new_file != null ? block.create_new_file : settings[ch + "_create_new_file"];
              el.checked = !!v;
            }
            var textItems = textItemsFromBlock(block);
            var imageItems = imageItemsFromBlock(block);
            var cap = $("emis-set-" + ch + "-caption");
            var capImg = $("emis-set-" + ch + "-caption-image");
            if (cap) {
              if (block.caption === false) cap.checked = false;
              else if (block.caption === true) cap.checked = true;
              else cap.checked = textItems.length > 0;
            }
            if (capImg) {
              if (block.caption_image === false) capImg.checked = false;
              else if (block.caption_image === true) capImg.checked = true;
              else capImg.checked = imageItems.length > 0;
            }
            if ($( "emis-set-" + ch + "-text-list")) {
              renderTextOverlays("emis-set-" + ch, textItems);
            }
            if ($("emis-set-" + ch + "-image-list")) {
              renderImageOverlays("emis-set-" + ch, imageItems);
            }
            bindOverlayLists(ch);
          });
          if (typeof syncPipeline === "function") syncPipeline();
          status(res.message || "Saved", "ok");
          spinBtn($("emis-settings-save"), false);
          busy("emis-settings-form", false);
          return request("catalog");
        })
        .then(function (data) {
          if (data && data.settings) {
            data.settings._emisForceSeed = true;
          }
          return applyCatalog(data);
        })
        .catch(function (err) {
          spinBtn($("emis-settings-save"), false);
          busy("emis-settings-form", false);
          status(err.message, "err");
        });
    });

    function downloadSettingsJson(filename, payload) {
      var blob = new Blob([JSON.stringify(payload, null, 2)], { type: "application/json;charset=utf-8" });
      var url = URL.createObjectURL(blob);
      var a = document.createElement("a");
      a.href = url;
      a.download = filename;
      document.body.appendChild(a);
      a.click();
      setTimeout(function () {
        URL.revokeObjectURL(url);
        a.remove();
      }, 500);
    }

    on("emis-settings-export", "click", function () {
      status("Preparing settings export…", "wait");
      request("settings/export")
        .then(function (res) {
          var stamp = new Date().toISOString().slice(0, 10);
          var payload = res;
          // REST may wrap under data or return envelope fields at top
          if (res && res.settings && res.format) {
            payload = res;
          } else if (res && res.settings) {
            payload = {
              format: "easy-mcp-image-studio-settings",
              version: 1,
              exported_at: new Date().toISOString(),
              settings: res.settings,
              note: res.note || "API keys are not included.",
            };
          }
          downloadSettingsJson("emis-settings-" + stamp + ".json", payload);
          status("Settings exported (no API keys)", "ok");
        })
        .catch(function (err) {
          status(err.message || "Export failed", "err");
        });
    });

    on("emis-settings-import", "click", function () {
      var inp = $("emis-settings-import-file");
      if (inp) inp.click();
    });

    on("emis-settings-import-file", "change", function () {
      var inp = $("emis-settings-import-file");
      if (!inp || !inp.files || !inp.files[0]) return;
      var file = inp.files[0];
      inp.value = "";
      status("Reading " + file.name + "…", "wait");
      var reader = new FileReader();
      reader.onerror = function () {
        status("Could not read file", "err");
      };
      reader.onload = function () {
        var parsed;
        try {
          parsed = JSON.parse(String(reader.result || ""));
        } catch (e) {
          status("Invalid JSON file", "err");
          return;
        }
        var body = {};
        if (parsed && parsed.settings && typeof parsed.settings === "object") {
          body = { settings: parsed.settings };
        } else if (parsed && parsed.pipelines) {
          body = { settings: parsed };
        } else if (parsed && typeof parsed === "object") {
          body = { settings: parsed };
        } else {
          status("No settings object in file", "err");
          return;
        }
        var hasCreds = body.settings && body.settings.credentials;
        var include = false;
        if (hasCreds) {
          include = window.confirm(
            "This file includes a credentials block.\n\nOK = import non-masked secrets from the file\nCancel = import options only, keep API keys on this site"
          );
        }
        body.include_credentials = !!include;
        if (!window.confirm("Import settings from «" + file.name + "»? Pipelines and options will be overwritten from the file.")) {
          status("Import cancelled", "ok");
          return;
        }
        status("Importing settings…", "wait");
        request("settings/import", "POST", body)
          .then(function (res) {
            settings = res.settings || {};
            settings._emisForceSeed = true;
            status(res.message || "Settings imported", "ok");
            return request("catalog");
          })
          .then(function (data) {
            if (data && data.settings) data.settings._emisForceSeed = true;
            return applyCatalog(data);
          })
          .catch(function (err) {
            status(err.message || "Import failed", "err");
          });
      };
      reader.readAsText(file);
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
