# Trip driver and bus reassignment

The supervisor endpoints `GET /api/v1/trips/{tripSheetEntry}/available-drivers` and
`GET /api/v1/trips/{tripSheetEntry}/available-vehicles` list active, eligible resources,
including resources assigned to overlapping trips. Each item has a `conflicts` array
with the affected trip entry, code, service, date, duty times, status, and current
driver and vehicle IDs.
Use `search` to match driver name or code, or vehicle number or code. Both lists
accept `page` and `per_page` (10 by default, up to 100). Results are returned in
`data.data`, with pagination fields such as `current_page`, `last_page`, and `total`
under `data`.

For `PATCH /api/v1/trips/{tripSheetEntry}/driver` and
`PATCH /api/v1/trips/{tripSheetEntry}/vehicle`, send `driver_profile_id` or `vehicle_id`.
If the selection would displace an assignment, the API returns HTTP 409 with
`confirmation_required: true`, `conflicts`, and a `confirmation` token. Show the
conflicts to the user. After approval, repeat the PATCH with the same resource ID
and `confirmation` token. If the affected trips change meanwhile, the API asks for
fresh confirmation. A successful transfer clears both driver and bus from each
overlapping old trip, assigns the selected resource to the requested trip, and
records the actor and date/time in trip assignment history.

The roster screen and monthly import use the same transfer rules. Import rows run
in file order; the last overlapping row receives the resource.
