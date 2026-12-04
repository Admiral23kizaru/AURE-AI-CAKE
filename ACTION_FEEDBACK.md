# Record-action feedback

AI-CAKE uses a shared [SweetAlert2 11.26.25 asset](https://github.com/sweetalert2/sweetalert2/releases/tag/v11.26.25), pinned by version and SHA-256 integrity. No plugin, MCP server, or package manager is needed. The app keeps its inline server feedback and falls back to browser confirmation if the CDN is down.

| Page or endpoint | Action feedback |
| --- | --- |
| `admin/cakes.php`, `admin/categories.php`, `admin/addons.php` | Create/edit success; archive or delete confirmation; server errors. Add-on stock corrections also report the result. |
| `admin/options.php` | Create/edit options, assign/unassign compatibility, toggle availability. Confirm unassigning or deactivating. |
| `admin/accounts.php` | Create/edit/link accounts; confirm activation/deactivation. |
| `admin/add_quantity.php`, `staff/add_quantity.php`, `staff/addons.php` | Stock correction feedback. |
| `admin/capacity.php`, `admin/shop.php`, `admin/readiness.php` | Capacity, pickup shop, and existing price confirmation saves. |
| `admin/orders.php`, `staff/unified_orders.php` | Status, pricing, size and discount saves; confirm cancellation, completion, and manual SMS. |
| `staff/assisted_order.php` | Confirmation after placement and error feedback on failure. |
| `account.php`, `favorites.php`, `review.php`, `legacy_claim.php` | Profile/password updates, save/remove favorites, review submissions, and previous-order linking. Confirm removing a favorite. |
| `cake_add.php`, `cart.php` | Cart add/edit feedback, removal confirmation, and relevant validation notices. |
| `checkout.php` → `cash_payment.php` / `gcash_payment.php` | Cash order placement feedback and checkout errors. GCash still redirects to the payment provider; payment acceptance logic is unchanged. |
| `ai_cake.php`, `proceed_ai_cakes.php`, `design_conversation.php`, `staff/conversation.php` | AI design save confirmation and outcome, AI order placement, and conversation errors. |
| `order_details.php` | Customer cancellation confirmation and outcome. |

Read-only navigation, opening Edit pages, search/filtering, authentication, background jobs, and provider callbacks don't require a record-action confirmation. The order and catalog aliases use the shared destination. Confirmations preserve the original form method, submitted button and CSRF field; they do not replace server validation.

Deploy the changed application files together with `inc/action_feedback.php` and `assets/js/action-feedback.js`. On a test account, dismiss a delete/order cancellation and verify nothing changes; then confirm on a disposable test record. Check that a save reports success, an invalid save reports an error, and the form remains usable with the SweetAlert2 CDN blocked. Do not use real orders or customer records for destructive tests.
