=== Easy MCP Image Studio ===
Contributors: siteowner
Tags: mcp, images, unsplash, wikimedia, openai, grok
Requires at least: 6.0
Tested up to: 6.9
Requires PHP: 7.4
Stable tag: 1.0.8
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

== Changelog ==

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
