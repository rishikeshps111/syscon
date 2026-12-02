# Flutter push notification contract

The Flutter applications are maintained outside this Laravel repository. This document defines the server contract for their Firebase Messaging integration.

## Registration and inbox

- Log in with `/api/v1/login` and include `fcm_token` and `platform` (`android` or `ios`), or register/refresh the token with `PUT /api/v1/device-token` using the bearer token.
- On token refresh, register the new token. API logout removes device registrations linked to that API session, even without `fcm_token`. Send the current `fcm_token` on logout as well to remove registrations created before session linking was introduced. Logging out of one app leaves the other app's registration intact.
- Load persistent messages with `GET /api/v1/notifications/messages?per_page=20&page=1`. Records include `id`, `type`, `title`, `body`, `priority`, `payload`, `status`, `created_at`, and `read_at`.
- Mark one message read with `PATCH /api/v1/notifications/messages/{id}/read`. The existing `GET /api/v1/notifications` remains the today-trip feed.

## FCM data payloads

All data values in Firebase messages are strings. The common fields are `type`, `notification_id`, and `priority` (`low`, `medium`, `high`). The notification title and body are also sent in FCM's `notification` field.

| `type` | Additional data | Flutter destination |
| --- | --- | --- |
| `trip_allocated` | `trip_sheet_entry_id`, `trip_no`, `trip_date` (`YYYY-MM-DD`), `trip_time` (`HH:mm`), `reporting_time` (`HH:mm`), `roster_id`, `roster_code` | Driver trip detail |
| `trip_driver_change` | Same trip data | Driver trip detail or assignment list |
| `trip_vehicle_change` | Same trip data, `old_vehicle_id` | Driver trip detail |
| `roster_reassignment` | `roster_id`, `roster_code`, `duty_date`, `depot_id` | Operations roster detail |
| `salary_revision` | `salary_revision_id`, `effective_month` (`YYYY-MM-DD`) | Authenticated salary screen; the push does not contain amounts |
| `salary_template_change` | `salary_template_id`, `app_type` | Every active user with a registered token receives a template update. The title is `SalaryUpdate`; the message shows the sum of positive earning component increases in rupees, or a general update message when there is no increase. A user registered in both apps receives one push in each app. |
| `custom_message` | `batch_id` | Notification detail |

Use Firebase Messaging handlers for foreground messages, background messages, initial launch from a terminated state, and notification taps. Refresh the inbox after opening the app or receiving a push. Show the priority label from the inbox record. The app should use `notification_id` to avoid displaying the same push twice when both foreground and system notification handlers run.

Delivery requires a configured Firebase project and service-account credentials for the Driver and Operations app types, and a running Laravel queue worker for queued salary and custom messages. Staff, Controllers, and Supervisors use the Operations app configuration; Drivers use the Driver configuration.
