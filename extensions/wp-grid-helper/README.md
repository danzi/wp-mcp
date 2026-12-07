# WP Grid Helper

Chrome extension for **Easy MCP Grids** (`admin.php?page=emg-grids`).

## API (easy-mcp-grids/v1)

| Method | Path | Body |
|--------|------|------|
| GET | `/grids` | list grids |
| POST | `/grids/get` | `{ grid_id, offset?, limit? }` |
| POST | `/filter` | `{ grid_id, column?, op, value, offset?, limit? }` |
| POST | `/cells` | `{ grid_id, patches: [{ row_id, cells }] }` |

Auth: WordPress Application Password (same as other helpers).

## Settings

- **WordPress** — site URL, user, app password, domain regexps, refresh
- **Grid** — anchor field/op/value, ±N, thumb/title/description column keys, search columns, display/editable fields
- **Panel** — dock icon visuals

## Panel

1. Grid selector (auto if one grid; remembered)
2. Search (filter `contains` across columns or one search column)
3. List window around last row matching anchor
4. Detail: ordered fields, Copy all, Save on editable columns via `/cells`

## Load unpacked

Chrome → Extensions → Developer mode → Load unpacked → this folder.
