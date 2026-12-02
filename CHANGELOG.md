# CHANGELOG

## 14.2.0 (2026-11-28)

- Integration notification signatures are now verified against the public keys publihsed by xendit through https://tpi-assets.xendit.co/keys/jwk.json instead of keys bundled in the module, so key rotation no longer requires a module release
- Add `Helper/JwksProvider.php`: fetches the JWKS, converts the EC P-384 JWKs to PEM, caches them for 12 hours (plus a 30-day last-known-good copy), and on a verification failure forces at most one refresh every 5 minutes
- Delete `Helper/IntegrationNotificationKeys.php` (hard-coded staging/production PEM keys)
- `Controller/Checkout/IntegrationNotification.php`: verification no longer depends on `payment/xendit/xendit_app_env`, and it fails closed (HTTP 401) when no public keys can be loaded

**Migration notes:**

- Run `bin/magento setup:upgrade` and `bin/magento setup:di:compile` after updating (the controller constructor changed)
- The server must allow outbound HTTPS requests to `tpi-assets.xendit.co`, otherwise payment notifications are rejected with 401 (Xendit retries them)

## 14.1.0 (2026-08-19)

**BREAKING CHANGE:** Legacy Invoice flow removed. Payment Session is now the only checkout flow.

- Delete `Controller/Checkout/Notification.php` — legacy Invoice webhook handler removed; `/xendit/checkout/notification` returns 404
- Delete `Helper/ErrorHandler.php` — only used by legacy Invoice API calls
- Remove legacy Invoice methods from `Controller/Checkout/Invoice.php`: `getApiRequestData()`, `createInvoice()`, `getXenditRedirectUrl()`, `changePendingPaymentStatus()`, `addInvoiceData()`
- Remove legacy Invoice methods from `Controller/Checkout/InvoiceMultishipping.php`: `createInvoice()`, `getXenditRedirectUrl()`, `addInvoiceData()`
- Remove from `Controller/Checkout/AbstractAction.php`: `getXenditCallbackUrl()`, `getErrorHandler()`, `ErrorHandler` dependency
- Remove from `Helper/Data.php`: `isPaymentSessionEnabled()`, `extractXenditInvoiceCustomerFromOrder()`, `extractXenditInvoiceCustomerAddress()`, `getExternalId()`, `getExternalIdPrefix()`, `extractOrderFees()`, `mergeFeesObject()`
- Remove `external_id_prefix` admin config field and default value
- Inline Payment Session flow directly in `execute()` for both `Invoice` and `InvoiceMultishipping` controllers

**Migration notes:**

- Run `bin/magento setup:upgrade` after updating
- All in-flight Invoice orders must have settled/expired before upgrading (Xendit invoices expire within 24-48h)
- New orders use Payment Session exclusively; webhooks arrive at `/xendit/checkout/integrationNotification`
- To rollback, downgrade to v13.1.0

## 13.1.0 (2026-08-12)

**BREAKING CHANGE:** Payment Session is now always enabled for all merchants.

- Remove Payment Session toggle from admin configuration
- `isPaymentSessionEnabled()` now always returns `true`
- Legacy Invoice flow is deprecated and will be removed in v14.0.0
- Existing merchants using legacy Invoice flow will automatically switch to Payment Session on upgrade

**Migration notes:**

- Run `bin/magento setup:upgrade` after updating
- All checkouts will use the Payment Session flow
- In-flight Invoice orders will still complete via the existing webhook handler (`Notification.php`)
- To rollback, downgrade to v13.0.x

## 13.0.2 (2026-07-03)

- Fix PHP 8.5 compatibility: remove deprecated `openssl_free_key()` call
- Fix PHP 8.5 compatibility: replace deprecated `(double)` cast with `(float)`

## 13.0.1 (2026-06-03)

- Fix Signature Verification (DER conversion for OpenSSL)

## 13.0.0 (2026-05-05)

- Payment Session checkout flow enabled through toggling in admin

## 12.1.6 (2025-11-05)

- check if api key is configured

## 12.1.5 (2025-11-03)

- fix enable to work as expected

## 12.1.4 (2025-10-30)

- add logs for debugging

## 12.1.3 (2025-10-30)

- configurable xendit url on developer mode

## 12.1.2 (2025-10-22)

- backward compat with php 7

## 12.1.1 (2025-10-08)

- support php 8.4

## 12.1.0 (2025-10-08)

- single xendit button for checkout
- cleanup cc and cc subscriptions and promo

## 12.0.4 (2025-02-25)

- Fix Undefined variable $xenditSerializerJson
- Upgrade using Laminas\Http\Request from previous Zend\Http\Request on several class

## 12.0.3 (2024-11-25)

- Remove UangMe as a payment method (regular & invoice multishipping)

## 12.0.1 (2024-01-11)

- Support Xendit invoice fees

## 12.0.0 (2023-11-21)

- Update xendit url

## 11.0.1 (2023-10-26)

- Fix wrong subtotal in Xendit invoice (Remove Order child items)

## 11.0.0 (2023-10-17)

Improvements:

- Raise AstraPay limit to 20M IDR
- Add BDO Direct Debit
- Add CIMB VA
- Add Direct Debit (ChinaBank)
- Add JeniusPay

## 10.0.4 (2023-05-23)

Improvements:

- Update new ShopeePay icon

## 10.0.3 (2023-05-11)

Improvements:

- Implementation debug logging

## 10.0.2 (2023-03-21)

Improvements:

- Update min/max total of Akulaku

## 10.0.1 (2023-02-13)

Improvements:

- Fix the order item price

## 10.0.0 (2023-01-10)

Features:

- Add new IDR payment: BSS VA

## 9.0.1 (2022-12-16)

Features:

- Implement Xendit metric
- Fix get payment_method from URL query

## 9.0.0 (2022-10-26)

Features:

- Add new IDR payment: Atome

## 8.0.0 (2022-10-26)

Features:

- Add new PH payment: LBC

## 7.0.0 (2022-10-12)

Features:

- Add new PH payment: ECPay School

## 6.0.0 (2022-09-06)

Features:

- Add new PH payment: Direct debit RCBC
- Change payment icon for PayMaya
- Reduce QRIS limit to 1 IDR

## 5.0.0 (2022-08-19)

Features:

- Add new IDR payment Akulaku

Improvements:

- Webhook update order status improvements

## 4.0.1 (2022-08-01)

Improvements:

- Compatible with PHP 8.1.0

## 4.0.0 (2022-07-26)

Improvements:

- Add new IDR payment: AstraPay
- Published repo to Packagist

## 3.9.1 (2022-07-12)

Improvements:

- Multishipping checkout with Xendit payment improvements

## 3.9.0 (2022-06-28)

Improvements:

- Remove the CC subscription

## 3.8.0 (2022-05-09)

Features:

- Add new IDR payment: Uangme

## 3.7.0 (2022-04-06)

Features:

- Add new PH payment: ShopeePay

## 3.6.0 (2022-03-22)

Features:

- Add new PH payment: Cashalo

## 3.5.0 (2022-03-08)

Improvements:

- Code refactoring
- Update extension compatible with Magento 2.4.3

## 3.4.0 (2022-02-18)

Features:

- Add new PH payment methods:
  - 7Eleven
  - BillEase
  - Cebuana
  - Direct Debit (BPI)
  - Direct Debit (UBP)
  - ECPay Loans
  - GCash
  - GrabPay
  - M Lhuillier
  - Palawan
  - Paymaya

- Add new ID payment methods:
  - Bank Transfer - BJB
  - Bank Transfer - BSI

- Add payment icons

Improvements:

- Fix truncate decimal amount on refunding for Credit card
- Hide/Show the payment setting based on the currency

## 3.3.1 (2021-11-25)

Improvements:

- Fix rounding amount on create invoice
- Hide payment if Xendit setting disabled

## 3.3.0 (2021-11-11)

Improvements:

- Migrate QRIS (QR Codes) to XenInvoice
- Add category on create invoice

## 3.2.0 (2021-11-02)

Improvements:

- Migrate Kredivo to XenInvoice
- Data housekeeping

## 3.1.0 (2021-10-03)

Improvements:

- Add Shopeepay payment method
- Add WA and SMS notification

## 3.0.1 (2021-08-09)

Bugfix:

- Improve Order ID retrieval

## 3.0.0 (2021-03-30)

Improvements:

- Add compatibility for Magento Enterprise (Require Magento 2.3 & PHP 7.3 or above)

## 2.7.0 (2021-02-01)

Improvements:

- Move Cards Payment Method to Invoice

## 2.6.0 (2021-01-19)

Improvements:

- Standardize Error Message

## 2.5.0 (2020-12-16)

Improvements:

- Migrate OVO to using XenInvoice

## 2.4.3 (2020-12-10)

Improvements:

- Improve callback endpoint security to check order number from source of truth

## 2.4.2 (2020-11-23)

Improvements:

- Check order status before cancelling through failure endpoint

## 2.4.1 (2020-11-06)

Improvements:

- Add OVO phone validation
- Set default order status for Invoice methods

## 2.4.0 (2020-11-02)

Features:

- Add DANA payment method
- Add Indomaret payment method

## 2.3.0 (2020-10-06)

Features:

- Enable custom external ID

## 2.2.2 (2020-10-01)

Bugfix:

- Handle invoice paid with OVO
- Remove auto cancellation feature for now

## 2.2.1 (2020-09-28)

Improvements:

- Add `Send Email Notification` setting
- Fix invoice email format
- Disable Xendit multishipping when plugin in not enabled
- Support Sprint multishipping in Xendit's ecosystem

## 2.2.0 (2020-09-15)

Features:

- Add Credit Card Subscription payment method

## 2.1.0 (2020-09-04)

Features:

- Add Credit Card Installment payment method

## 2.0.1 (2020-06-11)

Bugfix:

- Support order ID with prefix (single and multishipping)
- Fix OVO callback for single checkout

## 2.0.0 (2020-06-01)

Features:

- Support multishipping checkout

## 1.7.0 (2020-04-03)

Improvement:

- Change OVO flow to reduce timeout case

## 1.6.2 (2020-02-24)

Bugfix:

- Modify external_id format

## 1.6.1 (2019-11-26)

Bugfix:

- Move payment complete process for OVO to notification endpoint
- Modify notification endpoint to cater both invoice and ewallet callback

## 1.6.0 (2019-11-01)

Features:

- Add bank promo feature for credit card
- Promo will be counted on Xendit side based on Magento sales rule

## 1.5.0 (2019-10-15)

Features:

- Enable merchant to select specific payment method they want to use

## 1.4.0 (2019-10-11)

Features:

- Add new pop up payment mode for cards payment
- Add new settings to choose between form or pop up on cards payment
- Redesign settings page

## 1.3.1 (2019-09-19)

Improvements:

- Add support for Magento 2.1 version

Dependencies:

- Copied Magento's `Serialize` lib interface. This is because we use this lib and it doesn't exist on Magento 2.1

## 1.3.0 (2019-09-05)

Features:

- Add refund functionality for payment made by cards payment

## 1.2.1 (2019-08-22)

Improvements:

- Map system's failure reason to an actionable explanation for better next step for end user

## 1.2.0 (2019-08-19)

Features:

- Remove callback URL abstraction on setting page, so merchant won't need to input it on their Xendit dashboard anymore
- Change API request data interface when creating invoice

## 1.1.0 (2019-07-29)

Features:

- New payment methods:
  - OVO
  - Alfamart
  - BCA Bank Transfer
- New cron to automatically cancel expired order. Please check readme on how to activate this.

## 1.0.0 (2019-07-19)

Initial version

Features:

- Standard Xendit payment method:
  - Cards payment
  - Mandiri Bank Transfer
  - BNI Bank Transfer
  - BRI Bank Transfer
  - Permata Bank Transfer
  - Alfamart
