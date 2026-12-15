=== Easy MCP Image Studio ===
Contributors: siteowner
Tags: mcp, images, unsplash, wikimedia, openai, grok
Requires at least: 6.0
Tested up to: 6.9
Requires PHP: 7.4
Stable tag: 1.1.166
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Pick Wikimedia/Unsplash photos or generate OpenAI/Grok images. MCP + REST proxy, dashboard, history, save to media.

== Description ==

WordPress proxies stock search and image generation so MCP clients and the dashboard never talk to Unsplash/OpenAI/xAI directly.

Tools:

1. **easy-mcp-image-studio/catalog** – services, models, pipeline settings, last results
2. **easy-mcp-image-studio/search** – pick: wikimedia | unsplash
3. **easy-mcp-image-studio/generate** – openai | grok, optional save_to_media, strip_meta, unify
4. **easy-mcp-image-studio/save-to-media** – download a search URL into the library
5. **easy-mcp-image-studio/upload** – bytes_base64 into the library
6. **easy-mcp-image-studio/library** – list media images
7. **easy-mcp-image-studio/apply-library** – strip/unify existing media IDs
8. **easy-mcp-image-studio/history** – studio log
9. **easy-mcp-image-studio/delete-history** – delete rows or clear=true

Dashboard: Image Studio menu (Pick, Generate, Library, History, Settings).

Sizes are shown as picture cards (aspect rectangles). OpenAI uses pixel sizes. Grok uses aspect + 1k/2k (`16:9@1k`).

Omit API fields to use last saved / catalog defaults.

Credentials per service in Settings, or wp-config constants:

* EMIS_UNSPLASH_ACCESS_KEY
* EMIS_OPENAI_API_KEY / EMIS_OPENAI_ENDPOINT
* EMIS_GROK_API_KEY / EMIS_GROK_ENDPOINT
* EMIS_DEBUG

Bundled fonts (OFL): Noto Sans Symbols + Noto Sans Symbols 2 in assets/fonts/.
On activate (and first load) they are copied to uploads/easy-mcp-image-studio/fonts/

== Changelog ==

= 1.1.166 =
* Smart Layout: Reset button next to Save — discards unsaved edits and restores the preset to the last saved version (also resets undo history to that baseline)

= 1.1.165 =
* Smart Layout canvas: mode badges (content / zone · wrap / expand) are semi-transparent by default; ~10% opacity when the zone is selected so they do not cover the preview

= 1.1.164 =
* Smart Layout: selecting Mono/Sans/Serif (or any builtin) no longer snaps Font back to "custom" when a leftover custom file was still in the hidden dropdown

= 1.1.163 =
* Smart Layout: image / image_set Placeholder accepts a URL — canvas shows the picture (same role as sample text for text zones)
* Smart Layout: Duplicate preset button (clone open preset with new id/name, then Save)
* Smart Layout: Copy / Paste zone between presets (toolbar icons + in-memory clipboard; optional system clipboard JSON)

= 1.1.161 =
* Smart Layout presets: Floating position (float_pos + float_x/y ranges) is now a first-class zone setting —
  same fields as free text/image overlays. Saved with the preset, applied on role merge (text + image + image_set),
  and exposed in the zone editor UI. Pull / Create elements for preset copy float settings onto matching overlays.

= 1.1.160 =
* Floating position for text/image overlays: float_pos + float_x_min/max + float_y_min/max (px).
  When enabled, each render randomly offsets left/top within the range (zone/settings/MCP).
* MCP: layout_preset already selects Smart Layout preset on generate / apply-library / save / upload.
* Bundle Noto Sans Symbols + Noto Sans Symbols 2 (OFL) in assets/fonts/; auto-copy to uploads on activate/first load.

= 1.1.158 =
* Caption stroke engine (Settings): choose native threshold + method for thick strokes (native ★ recommended / morphology / ring legacy).
* Default: native up to 11 px, then native (fast IM best-practice path). Removes forced multi-offset ring at stroke ≥ 8.
* Ring remains available as explicit slow option for perfectly hollow outlines.


= 1.1.157 =
* Debug for 502 on captions: timed/memory logs on caption pipeline (Imagick/GD + TextOverlay) when EMIS_DEBUG or emis_debug is on. Look for [EMIS][debug][caption] and [EMIS][debug][pipeline] in PHP error_log.
* set_time_limit(300) when processing captions/overlays to reduce proxy 502 from short PHP max_execution_time.

= 1.1.156 =
* Fix PHP Deprecated: Imagick::setImageOpacity() — use evaluateImage multiply on CHANNEL_ALPHA (grain fade + overlay opacity).


= 1.1.136 =
* Fix caption overflow upward on final image: expand/middle/bottom no longer push text above the frame (canvas margin hid the clip; output has no margin).
* Expand grows downward from zone top; clamp baseline/box to host top.
* Layout canvas preview pins expand text to top when content is tall.

= 1.1.104 =
* Text h_align: apply_line_align was missing on Imagick path (center/right never ran). Zone width used for align even with size_to_content.

= 1.1.103 =
* Layout: h_align/v_align always from preset zone when role-bound; Pull updates selects reliably.
* Library: inject new media after Create new file Apply; stop double refresh on delete.

= 1.1.102 =
* Library: fix page freeze — ajaxComplete no longer refreshes on every /wp/v2/media/ fetch; debounced refresh + observer.

= 1.1.101 =
* Library: refresh WP media grid after upload/apply/delete; Apply sits next to Delete; no double delete confirm.

= 1.1.100 =
* H/V align: per-line horizontal align inside the zone; vertical align for the text block.
* Layout apply no longer overwrites Settings color/bg/shadow from preset (geometry only). Pull still fills UI; user color overrides stick at render.

= 1.1.99 =
* text_overflow expand: server keeps font size, does not clip max_lines/max_chars, grows zone height with text (match layout canvas ZONE·EXPAND).
* size_to_content off + expand: background fills expanded zone, not the tiny authored box_h.
* Role lock only size-critical fields (position, zone W/H, font size, overflow mode) — color/bg/shadow/align stay editable after Pull.

= 1.1.96 =
* Pull / preset select / role change: apply ALL preset-owned fields 1:1 (align, wrap/size_to_content, zone W/H, max chars/lines, text direction, image rel size + H/V align, shadows, bg, …).
* Overlay cards expose the same fields the server merges from the preset.
* Library list refreshes after Save to media, Generate+save, Upload, and Library Apply (no page reload).
* CaptionConfig / ImageOverlayConfig accept the same fields client sends.

= 1.1.95 =
* When selecting a layout preset, apply its zone settings (position, size, font, style) into overlay cards with matching roles.
* New "Pull preset settings" button (page tabs + Settings channels) copies preset defaults into role-matched overlays without page reload.
* Keep full preset elements client-side so role lists and apply work after catalog load.

= 1.1.94 =
* Layout canvas: clear visual model — dashed zone vs solid content border; Size by content ON hugs text, OFF fills zone; padding can stick out past the zone; wrap clips text only.


= 1.1.93 =
* Create new file checkbox on all page tabs + all Settings channels; Library Apply actually sends the flag.


= 1.1.92 =
* Create new file option (keep original media; Library Apply writes a new attachment).
* Layout: wrap = fixed zone + clip; expand = grow down to canvas limit (independent of size_to_content).
* Size by content OFF shows full zone frame/bg; ON hugs text.


= 1.1.91 =
* Fix font key sanitizer (dejavu-sans etc. were forced to sans).
* Fix underline stripped in CaptionConfig::sanitize_flat.
* size_to_content OFF: background and box use full zone; text aligned inside (match layout canvas).


= 1.1.90 =
* Layout role dropdown lists only roles present on the selected layout preset (settings + page tabs).


= 1.1.89 =
* Underline for text overlays and Smart Layout (client + Imagick/GD).


= 1.1.88 =
* Custom font applies only when Font = custom.
* Remove default canvas text-shadow (shadow only when strength > 0).
* Text/image: H/V align, letter-spacing, line-height; Size by content + overflow wrap/expand (client + server fields).
* Settings text overlays get the same align/spacing/overflow controls.
* Preset-owned fields include align, spacing, size_to_content.


= 1.1.87 =
* Client: load custom fonts via @font-face on layout canvas (was using bare filename, font never applied).
* Preload all uploaded fonts after catalog/upload so overlays and Smart Layout preview match.


= 1.1.86 =
* Fix image overlay drop-shadow on Imagick (pad for blur, reliable silhouette).
* Layout canvas: show box-shadow for image zones; BG cycle button for shadow contrast checks.
* Selection outline no longer overrides image drop-shadow.


= 1.1.69 =
* Smart Layout Part 0–1: expanded built-in fonts; layout preset domain/repo/REST/CRUD admin tab; channel layout_* settings; role on captions; catalog.layouts + font_builtins.
* Apply engine and canvas editor not yet (Parts 2–3).

= 1.1.66 =
* MCP catalog: besides aspect ratios, return real output pixel sizes for providers/models.
* sizes[].width, sizes[].height, sizes[].resolution filled for OpenAI (exact), Grok (1k/2k long-side ≈1024/2048), Replicate (aspect@MP → approx ×16 grid).
* accepts.dimensions (OpenAI/Grok), accepts.dimensions_by_model and models[].dimensions / models[].accepts.dimensions (Replicate) map each size id to {width,height,label}.
* Generate size cards: name, aspect ratio, and real pixels under the ratio (smaller, muted). Grok 1k/2k and Replicate MP changes refresh the pixel line on cards.

= 1.1.65 =
* Fix: request captions[] / caption color+text were logged as applied but Settings text was drawn instead.
* Cause: ImageOverlayConfig::merge returned the full pipeline $base (including caption_items); PrepareMedia array_merge($caption, $images) then let Settings overwrite request text.
* CaptionConfig::merge and ImageOverlayConfig::merge now return only their own keys.

= 1.1.64 =

* Overlay contract: captions[] / caption_images[] arrays of objects only (no caption_text, JSON strings, string lists).
* Debug logs (Settings → Debug): overlay input snapshot, parsed flags, merge source (request|settings|none) and caption_texts.
* API response still returns caption_texts + caption_source.


= 1.1.63 =
* MCP/REST: normalize captions in every shape (array, JSON string, plain string, caption_text shorthand) before merge.
* Response includes caption_texts + caption_source (request|settings|none) for debugging.
* Ability schema: additionalProperties on overlay items; caption_text accepted as shorthand.

= 1.1.62 =
* Fix: decode captions/caption_images when sent as JSON strings (MCP/form) so request text is not ignored in favor of Settings.
* captions[] present = request items only (defaults + sent fields); Settings list not mixed into request items.

= 1.1.60 =
* Text/Image overlays: Reset button next to + Text / + Image (page = reload from Settings channel; Settings = clear list)
* MCP/REST: only captions[] / caption_images[] in ability schema — legacy caption_text, caption_color, caption_left… removed
* Legacy flat caption_* on a request are converted to one captions[] item then stripped (no longer merge onto Settings items)
* caption:true alone no longer forces Settings list; caption:false still clears; omit still uses Settings
* draw_items uses caption_items array only when present (empty = no text)

= 1.1.54 =
* Admin UI: checkboxes sit on one line with their label (Pick/Generate/Library/Settings/overlay cards)
* Page pipeline (Pick/Generate/Library): checkbox OFF now sends captions/caption_images as [] so this page wins over Settings (no silent fallback to stored overlays)
* Persist strip/unify/rename/caption/caption_image from page into pipelines[channel] together (not only top-level legacy keys)
* Upload/multipart same rule: always send overlay lists so OFF disables Settings text for that run

= 1.1.53 =
* New field: Shadow offset px (shadow_offset / caption_shadow_offset) — distance along shadow angle
* Text default offset 4px (min 2), image default 6px (min 3); strength controls opacity, blur controls soft edge


= 1.1.53 =
* Apply rotation also syncs Background rotation ° (live + on Apply)
* Shadow offset: minimum displacement in angle direction (text ≥2px, image ≥3px)
* Overlay merge: omit key = Settings; false/[] = off; non-empty array = those items only (no Settings style overwrite)


= 1.1.53 =
* Background overlay: own Rotation ° field (caption_bg_rotation / bg_rotation), independent of text rotation
* When bg angle equals text angle they still share one layer; different angles use separate layers


= 1.1.53 =
* Partial captions[] / caption_images[] items inherit missing style fields from Settings (no longer forced to hard-coded defaults)
* readTextOverlays: bg_opacity/padding/radius/left/top no longer collapse to 0 via ||


= 1.1.53 =
* Image overlay drop-shadow stronger and more reliable (Imagick COPYOPACITY silhouette; larger offset/alpha; auto blur when strength>0)
* Page/Library: when Text/Image overlay checkbox is OFF, request omits captions/caption_images so Settings pipeline is used (no longer forced empty [])
* Apply rotation checkbox label: syncs the image overlay Rotation ° field

= 1.1.48 =
* Text Background overlay now rotates with caption Rotation ° (drawn on the text layer, Imagick + GD)
* "Apply rotation to image overlays": changing Rotation ° live-updates image overlay rotation inputs while the checkbox is on

= 1.1.47 =
* Image overlay drop-shadow on GD path (was Imagick-only); stronger Imagick shadow alpha
* UI: "Apply rotation to image overlays" checkbox next to text Rotation ° (was logic-only)
* Settings: collapsible Unify options (crop/rotate/resize/color/grain/highlights)
* Settings: Image engines panel — shows Imagick/GD status, what each is for, install hints
* After Save Settings, Pick/Generate/Library page overlay lists re-seed from saved pipelines
* Page Image overlays checkbox persists caption_image into the channel pipeline
* admin.js version marker 1.1.47 (assets still cache-busted via EMIS_VERSION)

= 1.1.46 =
* Image overlay drop-shadow (shadow/shadow_angle/shadow_blur); drawn under the logo, above the host
* Text stays above image overlays so caption shadow is not hidden behind logos
* Overlay download: browser User-Agent + Referer (helps some HTTP 403 hosts)
* caption_images[] from request fully overrides Settings (empty = off)


= 1.1.41 =
* Removed legacy caption boolean from MCP schema; overlays controlled by captions[] / caption_images[]
* UI briefly list-only (restored in 1.1.46)


* Restored Text overlays / Image overlays checkboxes in sidebar and Settings (lists show only when checked)
* Apply still sends captions[] explicitly: off or empty list = no text; Settings cannot force overlays
* MCP unchanged: captions[] / caption_images[] only (no legacy caption boolean in schema)


= 1.1.40 =
* Library Apply / upload: page caption lists always sent explicitly; empty = no overlay (Settings no longer re-applied on Apply)

= 1.1.39 =
* Library: Apply pipeline button appears next to Delete permanently in bulk-select mode (fixed mode-select detection; no longer stuck after first toolbar paint)
* Library: right sidebar stays sticky so Apply remains reachable
* MCP/REST: captions[] explicitly overrides Settings; empty captions[] disables text (no fallback to Settings caption_text)
* MCP: captions string items and common text aliases (content/label) are accepted

= 1.0.8 =
* Library page uses the WordPress media grid (same as Media → Library)
* History clears Loading after filter change; red Delete button

= 1.0.6 =
* Persist pick/generate defaults from those pages; catalog no longer ships last search thumbs
* History: Select above checkboxes, red Delete only when selected; spinners on dynamic loads

= 1.0.5 =
* Top-level Image Studio menu: Pick, Generate, Library (upload + apply), History, Settings
* Clear all history at the bottom of Settings, red, double confirm

= 1.0.4 =
* Upload and Library tabs: pipeline on upload and on existing media IDs
* Per-run strip/unify flags; numeric crop/rotate/resize/grain/JPEG ranges
* History: delete selected, clear all, keep-last-N

= 1.0.3 =
* Strip metadata and pixel unify pipeline on save-to-media and generate→media. Nested unify steps in settings.

= 1.0.2 =
* History cards: Pick/Generate/Save badges, service/model/size/date, pager, kind filter

= 1.0.1 =
* History: collapsed API payload, generate preview thumbs
* Remember last pick/generate result; media_id/url in responses
* OpenAI models aligned with gpt-image-1-mini / 1.5; prices next to models

= 1.0.0 =
* Pick Wikimedia / Unsplash
* Generate OpenAI / Grok
* MCP abilities, REST, dashboard, history, media library
