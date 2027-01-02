# Acceptance checks

## Environment

The integration target was Magento Open Source 2.4.9 on PHP 8.4.18, in developer mode. Test orders used an isolated database, local products, offline payments and local provider handoffs with delivery of email disabled. Two store views with different themes were used. Checkout routing was enabled for the isolated tests. Test the final merchant configuration before enabling a public store.

## Acceptance in 1.0.0-rc.1

The isolated Magento Open Source 2.4.9 installation used PHP 8.4.18, MySQL 8.4, Luma, en_US and EUR. The database upgrade, schema status, dependency injection compilation and store readiness checks passed. The JSON deployment check returned success for the configured store and a failure with `store_not_found` for an unknown code. The browser tests used synthetic accounts and blocked external traffic. No live payment service was used.

| Browser and viewport | Shopper | Fulfillment and local method | Result |
| --- | --- | --- | --- |
| Chromium, 390 px | Guest | Flat rate, purchase order | €22.50. An interrupted update was retried before submission. |
| Chromium, 360 px | Signed in | Store pickup, check or money order | €15.00. The confirmation matched the selected location. |
| WebKit, 360 px | Guest | Store pickup, check or money order | €15.00. A repeated tap produced one order for the quote. |
| WebKit, 390 px | Signed in | Flat rate, purchase order | €22.50. The order belonged to the signed-in customer. |

An additional Chromium guest order injected a one-time exception immediately after Magento saved the order and dispatched its final submission event. The new recovery check recognized the purchase order and returned the €22.50 confirmation. The warning log recorded the exception class. No second placement was needed.

Two further WebKit orders repeated the guest and signed-in checks with longer page setup waits. The initial WebKit runs logged script-loader errors around navigation. In the repeats, the standalone checkout had no page errors. Five RequireJS script errors remained on the signed-in account page, and WebKit reported missing reporting configuration for the storefront's report-only CSP. Two login automation attempts stopped at ambiguous buttons before submission. The final run used the visible login form. Check the account page, script delivery and CSP on the intended storefront before deployment.

All seven completed orders had distinct, inactive quotes, one matching order per quote, one item, the expected payment and shipping method, currency and total, and no invoice or payment transaction. The review and confirmation fit the tested viewports. Every successful session ended with an empty cart.

The combined suite ran 441 PHP tests with 3,534 assertions across Checkout and 13 add-ons. Some provider modules were absent from the installed store. The suite was rerun with the required connector classes loaded in the isolated test harness. The 29 frontend tests, XML validation, PHP syntax checks and coding standard error checks passed.

The same PHP tests also exercised selected classes from Magento 2.4.7 and 2.4.8-p5 in the 2.4.9 test harness. PHP 8.4 reported implicit nullable parameters while loading Magento 2.4.7 classes. The initial strict run failed on those notices. The repeat recorded those specific notices separately while loading the older Magento sources. These are partial compatibility checks. Full installations, supported PHP runtimes and browser acceptance across the target versions remain in the [release checklist](#release-acceptance-still-required). Earlier performance measurements below belong to their named builds.

## Server and mobile timings in 0.6.4-rc.13

The isolated Magento Open Source 2.4.9 store used PHP 8.4.18 with OPcache, MySQL 8.4, developer mode, Luma, en_US and EUR. The same active cart per shopper contained one physical item, with delivery, eight pickup locations and local postcode suggestions available. The test alternated rc.12 and rc.13 in both orders. Each build used its own Magento cache and generated code. The server reported the active version on every checkout GET.

| Median in milliseconds | Guest rc.12 | Guest rc.13 | Signed in rc.12 | Signed in rc.13 |
| --- | ---: | ---: | ---: | ---: |
| Local PHP request | 148.8 | 118.7 | 171.0 | 125.3 |
| Local first byte | 149.4 | 119.3 | 171.6 | 125.9 |
| Mobile first byte | 269.5 | 202.7 | 374.5 | 276.0 |
| Mobile first contentful paint | 622 | 552 | 724 | 628 |
| Mobile form ready | 787 | 714.5 | 889.5 | 796.5 |

The local HTTP series used 12 measured pairs per role with a mobile user agent. Each build had one warm-up request per role before the measured requests. PHP time ran from entry to the Magento router through shutdown, excluding build selection. Local first byte included HTTP overhead. PHP time fell in 12 of 12 guest pairs and 11 of 12 signed-in pairs. Included files fell from 4,963 to 3,922 for guests and from 5,011 to 3,985 for signed-in shoppers. The final HTML for each role matched after excluding scripts and styles. The browser confirmed that only rc.13 had the separate incoming transition style. Both returned a private form with a form key and no-store caching.

Chromium emulated a 390 × 844 touch viewport with 100 ms latency, 4 Mbps down and 1.5 Mbps up. Browser caching was disabled. Each shopper had one excluded warm-up pair and eight measured pairs with two matching untimed server requests before each navigation. The clock stopped two animation frames after form enhancement. Both first byte and readiness improved in all eight guest pairs and four of eight signed-in pairs. The lower signed-in median came with substantial variability. The page loaded seven resources in each run. No initial form overflow or browser error was observed. Host load varied, and individual timings included spikes. These samples cover warm server performance and exclude time spent on the cart or submitting the order. Repeat on the merchant's production stack and physical devices.

The initial fixture had a different checkout controller configured on Luma. Its standard page failed in a theme template on both builds. Reconfiguring the isolated store to use its native Luma checkout restored the standard page. The table uses this corrected configuration. Both shopper types reached the native page via `?standard=1` and when the payment allowlist was empty. A fresh empty session redirected to the cart. Disabling layout deferral for the store restored standard block generation while retaining the standalone form.

The first confirmation tests found that Chromium could reject a document transition to a page without transition support. Adding the rule on the confirmation page alone did not reliably prevent the error. The final implementation removes the incoming transition style before submitting the order or wallet form. One earlier guest automation attempt timed out before review with no address save or order. Fresh sessions were used for the final run.

The final four mobile orders covered guest and signed-in shoppers with both flat rate delivery and in-store pickup. The browser confirmed €22.50 with a purchase order for delivery and €15.00 with check or money order for pickup. The arrival style was present on entry and absent at submission. Each confirmation showed the total, each cart emptied and no review or success page overflow or browser error was observed. Magento recorded one order per quote, the expected customer type, one item, matching shipping method, addresses and currency, and no invoice or payment transaction. These offline tests do not establish live wallet, card or provider performance.

## Mobile timings in 0.6.4-rc.12

The local Magento 2.4.9 fixture used Luma, developer mode, en_US and EUR. It offered eight stores for pickup, local postcode suggestions and delivery. Chromium emulated a 390 × 844 touch viewport with 100 ms latency, 4 Mbps down and 1.5 Mbps up during opening. The clock started at direct navigation to checkout and stopped two animation frames after form enhancement. These samples exclude time spent on the cart. This configuration differs from the prior static compression test.

The paired series reused the same active cart per shopper, disabled the browser cache and alternated the two code and asset sets. Each response reported its build. The test confirmed the initial pickup selector in the previous build and a lookup action in the new build. Each role had one warm-up pair, followed by six measured pairs. The new form was ready sooner in four pairs per role.

| Median in milliseconds | Guest rc.11 | Guest rc.12 | Signed in rc.11 | Signed in rc.12 |
| --- | ---: | ---: | ---: | ---: |
| Navigation to enhanced form | 1,135.5 | 1,052.5 | 984.5 | 966.5 |
| First byte | 559 | 522 | 436 | 451 |
| First contentful paint | 916 | 876 | 790 | 802 |
| First byte to enhanced form | 562 | 530 | 552 | 515 |

In the earlier sequential series, five fresh sessions per role and build gave opposite overall results. Guest readiness went from 1,087 to 1,241 ms and signed-in readiness from 1,088 to 1,211 ms. First byte rose from 487 to 694 ms and from 489 to 585 ms respectively. The interval after first byte improved in both series. The number of browser resource requests decreased from ten to seven. These small samples are sensitive to server load. They cannot predict the production change for a particular store.

A guest and a signed-in shopper completed offline purchase orders with delivery on each build at €22.50 per order. A separate guest order at 360 px tested the new pickup action, address retention, focus transfer, filtering eight locations by street, separate billing, €15 total, confirmation and an empty cart. Server-side render checks covered a saved selection and a missing location. Preparing an unavailable location was rejected. No provider captured funds.

A separate storefront with document transitions reproduced a skipped cart-to-checkout transition in three out of three delayed navigations. With the checkout stylesheet opting into same-origin transitions and removing root animation, three repeated navigations opened the form with no skipped transition. A subsequent signed-in order via the cart completed without that error. The timing series above preceded this CSS change. An independent invalid-state rejection during the product page step still occurs before checkout. Verify the theme’s product gallery navigation and add-to-cart redirects separately. Across both themes, the database matched all eight offline orders to unique inactive carts, expected addresses, the correct customer type, totals and references. All eight carts were empty on confirmation. No invoice or payment transaction was recorded.

## Mobile timings in 0.6.4-rc.11

The comparison used an isolated Magento Open Source 2.4.9 store, PHP 8.4.18, MySQL 8.4, Luma, en_US and EUR. Chrome 159 emulated a 390 × 844 touch screen. Each configuration alternated guest and signed-in checkout in fresh contexts, with one warm-up and five measured orders per role. Only the initial navigation had 100 ms latency, 4 Mbps down and 1.5 Mbps up. Updates, placement and confirmation used the local connection. No CPU throttling was applied.

| Median in milliseconds | Guest rc.10 | Guest rc.11 | Guest rc.11 gzip | Signed in rc.10 | Signed in rc.11 | Signed in rc.11 gzip |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| Cart click to enhanced form plus two frames | 600 | 642 | 433 | 651 | 631 | 521 |
| First byte | 209 | 223 | 210 | 256 | 226 | 288 |
| First contentful paint | 616 | 648 | 448 | 668 | 648 | 536 |
| Review update | 198 | 181 | 198 | 246 | 232 | 264 |
| Shipping update | 200 | 182 | 183 | 199 | 199 | 199 |
| Payment update | 184 | 184 | 199 | 199 | 200 | 216 |
| Place order to confirmation | 383 | 365 | 416 | 432 | 383 | 448 |
| Cart click to confirmation | 1,932 | 1,848 | 1,831 | 2,163 | 2,083 | 2,164 |

Gzip applied to six public consent and promotion assets. Encoded bytes fell from 117,365 to 27,971. Checkout HTML was unchanged by compression. Without that server setting the guest opening regressed by 42 ms and the signed-in opening improved by 20 ms. The compressed signed-in journey took effectively the same time as the baseline. Five additional unthrottled openings per role on rc.11 produced medians of 198 ms for guests and 201 ms for signed-in shoppers. These small sequential samples include server variability and automated input. They cannot establish production conversion or a market ranking. Timing runs preceded a follow-up cleanup of hidden wallet buttons during continuous review. Wallets were disabled in the timing runs.

All 36 comparison orders used an offline purchase order for €22.50 with delivery. The database confirmed distinct inactive carts, shipping and billing addresses, customer type, item quantity, currency, amount and reference. The storefront showed confirmation and an empty cart. Another guest order used a local postcode suggestion at 360 px with Insights enabled. Temporary, rolled-back invoice states verified partial revenue, one conversion at full payment, repeated reads and cancellation. No payment was captured. A second theme passed a guest and signed-in order at 390 px. Each run recorded a page error, including a browser view transition error in the signed-in run. No checkout overflow or CSP violation was observed there.

A separate local Magento frontend harness simulated a secure request for a guest and an authenticated shopper. The rendered offers used the installed payment method list. The PayPal action returned the cart start redirect. Apple Pay and Google Pay rendered native Braintree shortcut markup with substituted client tokens. All six replays returned to the cart. Insights recorded one hosted handoff per cart and zero new orders. Shipping to multiple addresses appeared only for the eligible account. An account with no stored cards saw no saved-card link. The harness blocked provider transport and did not execute the wallet sheets.

The static compression example passed Nginx configuration validation. Local HTTP requests for both the form script and stylesheet returned gzip and varied by Accept-Encoding. Decompressed and identity responses matched their source files byte for byte.

## Release acceptance still required

- Use merchant-authorized HTTPS provider sandboxes and compatible devices to confirm each wallet sheet, cancel, retry and successful return. Local controller tests use payment doubles. Check saved-card selection with an eligible test vault and complete native address splitting with an eligible cart.
- Verify Google Places and Loqate on approved provider test accounts. The local directory and simulated provider responses do not establish live provider behavior.
- Repeat the mobile flow on physical iOS and Android devices with screen readers, keyboard navigation, zoom and focus recovery. Complete a WCAG 2.2 AA audit before claiming conformance.
- Repeat installation, schema upgrades, storefront flows and payment integration checks on Magento 2.4.7 and 2.4.8 and remaining target themes when those environments are available. Measure field percentiles on production-like hosting with the intended caching and static compression.

## Mobile timings in 0.6.4-rc.10

Chrome 159 emulated a 390 × 844 touch viewport on a local Magento Open Source 2.4.9 store running PHP 8.4.18, MySQL 8.4, Luma, en_US and EUR in developer mode. Each run used a fresh browser context with external requests blocked. A test header selected rc.9 or rc.10 on the same store. After warm-up, each customer type completed five pairs of orders, alternating which build went first. Pilots, warm-ups and smaller screens are separate. Values are medians in milliseconds.

Chrome applied 100 ms latency, 4 Mbps download and 1.5 Mbps upload from the cart checkout button until the ready check and DOMContentLoaded had both completed. The rest of each order ran at local speed. No CPU throttling was applied. The guest filled in an address and the signed-in customer used a saved address. Each switched from free shipping to a €7.50 flat rate and selected Purchase Order. Each measured cart produced one €22.50 order with the correct reference, address and customer type. The cart was empty afterward. There were no payment transactions or invoices.

| Step (ms) | Guest rc.9 | Guest rc.10 | Signed in rc.9 | Signed in rc.10 |
| --- | ---: | ---: | ---: | ---: |
| Cart to form ready | 856 | 819 | 715 | 671 |
| First byte | 409 | 415 | 282 | 285 |
| First contentful paint | 864 | 832 | 720 | 684 |
| First byte to first contentful paint | 444 | 417 | 438 | 408 |
| Magento PHP request | 332 | 353 | 208 | 200 |
| Place order to confirmation | 681 | 780 | 482 | 447 |
| Cart to confirmation | 3,830 | 3,737 | 2,382 | 2,698 |

Readiness starts on the cart button click and ends two animation frames after the enhanced form appears. First byte and first contentful paint start at navigation. Their difference isolates the browser interval after the first byte. Placement ends two frames after the success heading appears. The full flow includes automated form entry and excludes login and cart setup. These overlapping intervals cannot be added together.

Across the comparison, external stylesheet and script tags fell from eight to six. Cookie Consent and Free Gift stayed enabled. Both Checkout assets were included in the document and the browser reported no CSP violations. In the guest runs the median HTML body grew from 28,841 to 45,040 bytes. Including the two Checkout asset bodies, the corresponding totals were 45,223 and 45,040 bytes. These figures exclude HTTP headers and other modules. A cached external asset can cost less on repeat visits.

### Time between automated actions

The signed-in full-flow median rose from 2,382 to 2,698 ms even though the form was ready sooner. Four additional signed-in orders recorded the time between rendered controls and the next automated action. These gaps include waiting for visible fields, entering the reference and tapping buttons. Neither version had a consistent advantage in these two pairs. The measured full flows include these waits. The diagnostic orders are excluded from the main comparison.

| Run | Review shown to delivery selection (ms) | Payment form shown to place click (ms) |
| --- | ---: | ---: |
| rc.9 · 1 | 134 | 154 |
| rc.10 · 1 | 202 | 502 |
| rc.10 · 2 | 450 | 352 |
| rc.9 · 2 | 518 | 518 |

### Opening without network emulation

A separate five pairs per customer type measured only the opening step in fresh browser contexts. No orders were submitted in this series. The paint entry was not always available when the browser was sampled, so paint statistics are omitted here.

| Step (ms) | Guest rc.9 | Guest rc.10 | Signed in rc.9 | Signed in rc.10 |
| --- | ---: | ---: | ---: | ---: |
| Cart to form ready | 242 | 224 | 318 | 242 |
| First byte | 183 | 177 | 206 | 205 |
| Magento PHP request | 178 | 172 | 201 | 201 |

### Smaller screens

One additional order per customer type used rc.10 at 360 × 800 with the same network profile during opening.

| Customer | Ready (ms) | Place to confirmation (ms) | Full flow (ms) |
| --- | ---: | ---: | ---: |
| Guest | 633 | 399 | 1,898 |
| Signed in | 628 | 417 | 2,115 |

Server load varied between runs. This comparison describes a local test of cold browser contexts. It cannot predict a physical phone, a production cache, human typing time or payment authorization.

## Mobile timings in 0.6.4-rc.9

A local Magento Open Source 2.4.9 store ran in developer mode with PHP 8.4.18, MySQL 8.4, Luma, en_US and EUR. Chrome 159 emulated a 390 × 844 touch viewport. Each run used a fresh browser context, blocked external requests and used the same loopback server. There was no network or CPU throttling. A local test header selected the PHP implementation from rc.8 or rc.9. Both versions used the same storefront script and server timers. An early rc.9 pilot stopped at review with an outdated generated delivery interceptor. Regenerating it resolved the failure before the timed comparison. That attempt created no order.

Each customer type completed five pairs of orders after a warm-up per version. The first version alternated between pairs. Pilots and warm-ups are excluded. The table shows medians in milliseconds. Lower values mean a shorter wait.

| Step | Guest rc.8 | Guest rc.9 | Signed in rc.8 | Signed in rc.9 |
| --- | ---: | ---: | ---: | ---: |
| Cart to ready form | 282 | 281 | 268 | 299 |
| First byte | 162 | 163 | 185 | 191 |
| First contentful paint | 216 | 216 | 248 | 252 |
| Review order | 199 | 198 | 244 | 245 |
| Change delivery | 199 | 200 | 216 | 217 |
| Change payment | 216 | 199 | 233 | 218 |
| Place order to confirmation | 382 | 380 | 431 | 416 |
| Cart to confirmation | 1,580 | 1,562 | 1,682 | 1,648 |
| Payment change, PHP request | 173 | 158 | 189 | 174 |
| Payment change, delivery and selection calls | 66 | 47 | 71 | 53 |

The full flow ranged from guest rc.8 1,549–2,031 ms, guest rc.9 1,545–1,793 ms, signed in rc.8 1,616–2,249 ms, signed in rc.9 1,632–2,517 ms.

The cart button started the clock. Readiness required the enhanced form followed by two animation frames. First byte and first contentful paint use navigation timing and paint timing, measured from navigation start. Review and choice measurements end two frames after the form update. Placement runs from the order button click to the success heading followed by two frames. The full flow includes automated field entry and browser interactions. It excludes login, adding the item and cart setup. The intervals overlap.

Each guest entered an address. Each signed-in buyer used the saved address. Both changed free shipping to a €7.50 flat rate, selected Purchase Order, entered a reference and submitted. Magento recorded a single €22.50 order per measured cart, including the €15 item and the correct reference. The cart was empty afterward. The offline method generated no charge or invoice.

The last two rows show the PHP request and the combined time spent in `Delivery::save()` and `Payment::select()` within that request. On all ten measured rc.9 payment changes, the quote was saved once instead of twice. The shipping information service still ran on initial review and delivery changes. Magento checked the payment method list twice on each payment change and once at placement. Placement ran the review and submission checks without either of the two earlier address reads. Server load varied, so small differences in the browser timings may reflect local conditions.

### Signed-in opening check

In the full flows, signed-in readiness rose from 268 to 299 ms. A separate check repeated only the signed-in opening step in ten alternating pairs at 390 × 844 px. Each fresh context used a cart with one item and the same saved address. Median readiness was 280.2 ms in rc.8 and 245.4 ms in rc.9. Median time to first byte was 176.3 and 186.0 ms respectively. Median first contentful paint was 232.0 and 232.0 ms. No orders were submitted in this check.

### Smaller viewport

The following separate rc.9 checks used a 360 × 800 viewport and one order per customer type.

| Customer | Ready (ms) | Place to confirmation (ms) | Full flow (ms) |
| --- | ---: | ---: | ---: |
| Guest | 215 | 381 | 1,549 |
| Signed in | 281 | 398 | 1,581 |

These results describe local automated browser runs. Physical phones, mobile networks, human typing time and third-party payment authorization require separate measurements.

## Mobile timings in 0.6.4-rc.8

A local Magento Open Source 2.4.9 store ran in developer mode with PHP 8.4.18, MySQL 8.4, Luma, en_US and EUR. Chrome 159 emulated a 390 × 844 touch viewport. Each run used a fresh browser context, blocked external requests and used the same loopback server. There was no network or CPU throttling. A test header selected the matching storefront script and summary template from rc.7 or rc.8. The other runtime files were identical.

Each customer type completed five pairs of orders after a warm-up per version. The first version alternated between pairs. Pilots and warm-ups are excluded. The table shows medians in milliseconds. Lower values mean a shorter wait.

| Step | Guest rc.7 | Guest rc.8 | Signed in rc.7 | Signed in rc.8 |
| --- | ---: | ---: | ---: | ---: |
| Cart to ready form | 494 | 386 | 349 | 350 |
| First byte | 307 | 324 | 237 | 227 |
| First contentful paint | 396 | 400 | 300 | 284 |
| Review order | 331 | 395 | 310 | 293 |
| Change delivery | 515 | 315 | 366 | 248 |
| Change payment | 449 | 382 | 366 | 265 |
| Place order to confirmation | 647 | 730 | 533 | 497 |
| Cart to confirmation | 2,910 | 2,830 | 2,266 | 1,898 |
| Delivery change to request start | 143 | 16 | 143 | 18 |
| Payment change to request start | 143 | 18 | 143 | 17 |

The full flow ranged from guest rc.7 2,197–4,685 ms, guest rc.8 1,865–4,510 ms, signed in rc.7 2,080–2,700 ms, signed in rc.8 1,761–2,147 ms.

The initial guest rc.7 pilot before warm-up took 4.90 seconds to reach the form and 9.27 seconds to reach confirmation. It provides a single startup observation. The first two signed-in pilots created valid orders but lacked complete timings because the test expected the guest order label. The corrected check recognized both formats. No pilots contributed to the medians.

The cart button started the clock. Readiness required the enhanced form followed by two animation frames. First byte and first contentful paint use navigation timing and paint timing, measured from navigation start. Review and choice measurements end two frames after the form update. Placement runs from the order button click to the success heading followed by two frames. The full flow includes automated field entry and browser interactions. It excludes login, adding the item and cart setup. The intervals overlap.

Each guest entered an address. Each signed-in buyer used the saved address. Both changed free shipping to a €7.50 flat rate, selected Purchase Order, entered a reference and submitted. Magento recorded a single €22.50 order per measured cart, including the €15 item and the correct reference. The cart was empty afterward. The offline method generated no charge or invoice.

The interval from a radio change to the update request isolates the scheduling change. Server load varied throughout the run. Small differences in page readiness or total duration do not establish a general speedup. The browser could load a lazy thumbnail before the summary opened, as observed in a pilot. No image bandwidth saving was inferred.

### Smaller viewport

The following separate rc.8 checks used a 360 × 800 viewport and one order per customer type.

| Customer | Ready (ms) | Place to confirmation (ms) | Full flow (ms) |
| --- | ---: | ---: | ---: |
| Guest | 281 | 516 | 2,264 |
| Signed in | 399 | 546 | 2,113 |

These results describe local automated browser runs. Physical phones, mobile networks, human typing time and third-party payment authorization require separate measurements.

## Delivery and payment updates in 0.6.4-rc.7

An isolated Magento Open Source 2.4.9 store with PHP 8.4, Luma, en_US and EUR ran the same five updates on 0.6.4-rc.6 and 0.6.4-rc.7. Each run used a fresh guest cart with one €15 item. The sequence started with free shipping and Check / Money order, switched to €7.50 flat rate, selected Purchase Order, switched to free shipping and selected Bank Transfer.

| Magento operation | 0.6.4-rc.6 | 0.6.4-rc.7 |
| --- | ---: | ---: |
| Payment method list calls during five updates | 13 | 8 |
| Shipping tax display setting reads for two rates per update | 10 | 5 |
| Shipping estimates | 5 | 5 |
| Separate eligibility lookup after the last review | 1 | 1 |

The selected shipping and payment codes, available methods, rate prices and totals matched at every step. These are server-side call counts. The test did not measure page load time or network latency.

In a separate Chrome touch session at 390 × 844, a guest added the item, entered the delivery details and changed the shipping and payment selections. The purchase order reference survived a shipping change and a switch to Bank Transfer and back. The page fit a 320 px viewport. The final request performed a fresh payment lookup. Magento saved one offline order with the reference, flat rate, €22.50 total and requested date. The success page showed the date and total, and the cart was empty. No invoice or capture was created.

Unit tests cover both tax display settings, a rejected rate, billing-only carts, missing or mismatched totals, partial payment data, pickup restrictions, and loss of payment eligibility after recalculation. This run used offline methods and browser emulation. The gateway checks below were performed on the preceding candidate.

## Mobile delivery payments in 0.6.4-rc.6

The isolated store ran Magento Open Source 2.4.9, PHP 8.4.18, MySQL 8.4 and Luma with en_US and EUR. Touch-enabled browser emulation covered a guest in Chrome at 390 × 844 and a signed-in customer in WebKit at 360 × 800. Each started with the product page and cart. The guest checkout and local payment page also fit a 320 px viewport. Outbound email was disabled. The installed Mollie 3.4.1 and native PayPal Express modules used synthetic credentials, local payment screens and local responses.

| Scenario | Observed result |
| --- | --- |
| Guest with iDEAL | Review, the local gateway and the saved Magento order agreed on €22.50 for a €15 item and €7.50 delivery. The return showed the delivery method, total and requested date. The mini cart cleared. Magento was awaiting confirmation until the local paid notification arrived. |
| Signed-in customer with Mollie bank transfer | The buyer used a saved address and chose a different date. The confirmation showed the selected delivery method, €22.50 total, date and a reminder to avoid a second payment. The original address book entry stayed unchanged. |
| Delayed and repeated notifications | A pending notification left the bank transfer without a capture or invoice. A subsequent paid notification moved the order to processing. Replaying paid notifications for both methods left exactly one capture and invoice per order. |
| Cancellation and retry | Canceling iDEAL restored one item and kept the delivery and billing addresses and paid delivery rate. Two cancellation notifications produced no invoice or capture. The buyer completed the same cart with Check / Money order. The confirmation showed the selected date, delivery and €22.50 total. Only one non-canceled order remained for the cart. |
| Guest with PayPal Express | Magento used the alternate PayPal start route on the first attempt. The browser blocked the external navigation before any provider request. No order or capture resulted. After routing that start URL to the local simulator, the same cart kept the €7.50 rate and the review, local approval, capture and confirmation all showed €22.50. The cart was empty on return. |
| Signed-in customer with PayPal Express | The buyer selected the saved address and free shipping. The review, local approval, capture and confirmation agreed on €15. The receipt showed free shipping, and the mini cart and cart page were empty. |
| Paid notification before iDEAL return | A guest entered different delivery and billing addresses. Both matched the correct address type in the order. After two paid notifications before the browser returned, the confirmation showed the chosen date, flat rate and €22.50 without a pending message. The cart was empty. The local gateway and confirmation fit 320 px without horizontal overflow. |

The six carts produced seven order records, including one canceled attempt. Five simulated payments each resulted in one invoice and one capture. The offline retry remained pending without a capture or invoice. All completed carts were inactive, and no delivery order had a pickup assignment. The PayPal Express handoffs carried no date request.

These checks cover local Magento integration and emulated touch browsers. No payment provider received a request or transferred funds. Physical devices, payment apps and live provider authorization remain unverified.

## Mobile pickup payments in 0.6.4-rc.5

Magento Open Source 2.4.9 ran in an isolated database with PHP 8.4.18, MySQL 8.4, Luma, en_US, EUR and two Magento Inventory pickup sources. Mobile browser emulation used touch input in Chrome at 390 × 844 and WebKit at 360 × 800. The guest pickup form also fit a 320 px viewport without horizontal scrolling. The installed Mollie 3.4.1 connector and native PayPal Express module used local provider responses, local payment screens and synthetic credentials. Email delivery was disabled. No funds were transferred.

| Check | Result |
| --- | --- |
| Store configuration | The initial empty selection allowed only the two configured direct methods. Magento's Admin configuration model saved one hosted method, then two, then an empty selection in a second store view without changing the first. The empty override also worked with a website selection. |
| Method restrictions | The Admin source excluded PayPal Express. Even when its code was inserted into the store configuration, PayPal Express stayed hidden for pickup. Both selected Mollie methods appeared. A unit test revoked the pickup selection after review and verified rejection before placement. |
| Guest in Chrome | The shopper added a €15 item, chose Harbor Store, selected a pickup date and approved simulated iDEAL payment. Magento showed the store address and requested date. Replaying the paid notification produced no duplicate capture or invoice. |
| Signed-in buyer in WebKit | The shopper loaded a saved address, selected Hill Store and chose bank transfer. The confirmation retained the pickup location and date. A pending notification left the order unpaid with no invoice. A later paid notification moved it to processing. Repeating it left one invoice and one capture. |
| Cancellation and recovery | Canceling iDEAL returned the guest to a cart with one item. The canceled order had no capture or invoice. The buyer kept the pickup location and billing details, then completed the same cart with Check / Money order. Only one non-canceled order remained for that cart. |
| PayPal Express with delivery | The guest selected standard delivery and approved the local PayPal simulation. Magento created a processing order without a pickup assignment or date request. The optional date was cleared before the redirect with an explanation. |

The first confirmations retained a stale mini cart count even though the cart page was empty. The native Magento cart refresh cleared the count on the offline retry and on repeat mobile orders with iDEAL pickup and PayPal Express delivery. Both pickup sources used the store address for shipping and retained the shopper's billing address. The signed-in address book remained unchanged.

The local simulation verifies the Magento checkout and return paths. It does not qualify physical phones, real payment apps, provider connectivity, settlement or production credentials. Test provider notifications and cancellation in the merchant's sandbox before enabling a method for pickup.

## Mobile checkout in 0.6.4-rc.4

The isolated store ran Magento Open Source 2.4.9, PHP 8.4.18 and MySQL 8.4 with Luma, en_US, EUR and the adaptive layout. The browser tests used separate touch-enabled mobile contexts for a guest in Chrome 159 at 390 × 844 and a signed-in customer in WebKit 26.5 at 360 × 800. They exercised the product page, cart, checkout and Magento confirmation. Outbound mail was disabled and payment methods were offline. These runs cover browser emulation. Physical phones, OS keyboards, payment apps and provider authorization require separate checks.

| Scenario | Observed result |
| --- | --- |
| Guest quantity change | The order summary opened on demand. After changing one unit to two and collapsing the summary, the shortcut reopened it and brought the edited input into view. Updating the quantity produced a €30 subtotal. |
| Interrupted billing refresh | The browser aborted the request for a separate billing address. **Retry update** loaded the billing fields and preserved the guest's email and city. The guest switched back to a single address. |
| Guest placement | Two items, €15 flat-rate shipping and Check / Money order produced a €45 order. Magento recorded the requested delivery date and the typed order note. |
| Signed-in customer | The shopper signed in, added one item and selected a saved address. An interrupted address load and a separate interrupted rate update both recovered with **Retry update**. The address book retained the original saved address. |
| Rotation and placement | The purchase order reference and requested date survived switching from 360 to 800 CSS pixels and back. Free shipping and Purchase Order produced a €15 order. |

Each success page led to an empty cart. Each completed checkout created one pending order with the expected identity, SKU, quantity, shipping and billing addresses, payment method, order note and amount. Both quotes became inactive. Neither offline order created an invoice or payment transaction.

The initial WebKit check exposed horizontal scrolling when a long saved address remained selected after a failed refresh. The selector now truncates the visible text while preserving its value. With the final CSS loaded from Magento, the interrupted address form, recovered details and review matched the viewport at 320, 360 and 390 CSS pixels. This last layout check stopped at the cart without placing an additional order.

For regression testing, interrupt a single fragment request before it reaches Magento, reconnect and tap **Retry update**. Check the refreshed controls and the order total. Repeat for a saved billing address and a payment change. The retry control must stay hidden for order submission and cart mutations. When testing with a slow connection, wait for the active refresh to complete before the next interaction.

## Signed-in checkout in 0.6.4-rc.3

The isolated Magento Open Source 2.4.9 store used PHP 8.4.18, MySQL 8.4, Luma, en_US and EUR. Two synthetic customers had separate saved addresses. Two pickup sources shared the website stock. One source held a single unit. Email delivery was disabled.

| Check | Observed result |
| --- | --- |
| Account and saved addresses | Another customer's address ID was rejected. An edited email could not change the signed-in identity. Both address books retained their original entries. |
| Browser checkout | A signed-in shopper added a €15 item, loaded their address, selected Harbor Store and chose Check / Money order. The confirmation showed the store address, January 4, 2027, the availability caveat and the instruction to wait for readiness. The order used the store address for pickup and the saved address for billing. |
| Availability and recovery | Removing stock after review blocked placement and left the cart active. The shopper chose a different store and placed the order without a date. The verified location appeared on its own. A posted replacement label was ignored. |
| Quantity and payment limits | Two units excluded the single-unit source. Only Check / Money order and Purchase Order were offered for pickup. A substituted iDEAL method failed. A €30 purchase order then retained its reference, requested date and pickup source. |
| Return to delivery | Switching from pickup to flat rate produced a €22.50 order with the buyer's address, delivery date, entrance and comment. No pickup assignment or location appeared. |

### Gateway checks with local provider responses

The installed Magento PayPal Express and Mollie 3.4.1 modules handled Magento checkout, redirects, returns and order processing. Local fixtures replaced remote provider calls and approval pages. No provider account or real payment was used.

| Method | Observed result |
| --- | --- |
| PayPal Express | Approval created a processing order. Cancellation returned the active cart without creating an order. The pre-order redirect did not carry optional date answers. |
| Mollie iDEAL | The return displayed the requested date. A paid webhook updated the pending order. Repeating the webhook did not duplicate the capture or invoice. Cancellation restored the cart and left the canceled order unpaid. Retrying with direct payment succeeded. |
| Mollie bank transfer | A pending response left the order unpaid without an invoice. A subsequent paid notification moved it to processing. |

Each simulated paid order had one capture and one invoice. Each completed cart had one non-canceled order and was inactive. Separate automated checks covered 166 PHP tests across 11 payment adapters and 17 JavaScript tests for Adobe Payments, Adyen and Braintree.

**Open provider acceptance.** No merchant sandbox credentials were configured. To complete external acceptance, configure test accounts in a staging store with HTTPS return URLs and reachable webhooks. Repeat approval, cancellation, delayed payment and duplicate notification checks with the applicable providers. Compare provider references, currency, totals and settlement state in both systems. Exercise any required challenges and confirm that a declined attempt leaves a recoverable cart. The local checks do not establish provider connectivity or live readiness.

## Guest order confirmation in 0.6.4-rc.2

The local run used Magento Open Source 2.4.9, PHP 8.4.18, MySQL 8.4, Luma, en_US, a synthetic physical product and the built-in calendar. Outbound mail was disabled. The fixture offered free shipping and a €7.50 flat rate. Check / Money order and Purchase Order were offline methods.

| Test | Observed result |
| --- | --- |
| Guest product page, cart, address, delivery, order questions and placement | One €15 item with flat rate produced a €22.50 order. The success page showed the localized requested date and the availability reminder. The order note contained the ISO date, entrance and comment. |
| Shipping changes | Switching to a method that excluded the date cleared it with a notice. An available date, the entrance answer and the note survived rate changes. |
| Invalid input | A closed date, a missing required answer, an unconfirmed quantity and a missing PO number each prevented placement. Corrected requests succeeded. |
| Calendar changed while the review was open | A new exclusion invalidated the old review. Two items remained in the cart at €30 with free shipping. Only the replacement date appeared on success and in the order note. |
| No date selected | The success page omitted the date for free shipping, including a purchase order with a date-like customer comment. |
| Repeated placement and confirmation | Replaying the same placement POST returned to the cart. The quote produced a single order. Reopening the one-time success route returned to the cart. |

Two fresh Chrome sessions completed the normal product-to-confirmation flow with and without a preferred date. An earlier shared-profile attempt returned to an empty cart during review and did not place an order. The cause was not established. The final isolated run had no page errors or failed resource responses.

For each completed order, compare the submitted item, quantity, shipping amount, payment method, addresses, order note and grand total with Magento. Confirm that the quote is inactive and that no second order exists for that quote. Repeat on each merchant theme. The pickup label and session isolation have unit coverage. This run did not qualify a live gateway, signed-in checkout or a physical pickup location.

## Preferred dates in 0.6.4-rc.1

1. In an isolated store, set the calendar to `*|0|1234567|15:00`. In the structured editor, add a global closure on March 28, 2027 and a flat rate closure from March 27 through March 29. Switch to plain text and back. Verify inherited settings remain read-only and that invalid leap days, missing starts and reversed ranges block saving.
2. Run the two [preview commands](Merchant.md#preview-the-dates). Flat rate starts on March 26 before cutoff and March 30 at cutoff. For `instore_pickup` at cutoff the first day is March 27 and March 28 remains excluded.
3. With the built-in selector active, choose a date, switch to a shipping method that excludes it, and verify the notice and blank selection. Switch between methods with a shared date and verify the choice stays selected. Check a payment handoff that cannot carry answers. It must explain when it clears the request.
4. Change the available dates after review and attempt placement. The old revision must be refused. Review a valid date and confirm its ISO value in the order note. A fully closed calendar must hide the optional selector without removing the shipping rate. Check that a separate booking adapter retains control for its eligible methods.

## Optional direct payment checks

With the B2B Credit Checkout adapter installed, enable Pay on Account and select it alongside Purchase Order. Verify both Admin lists and run `php bin/magento kramkit:checkout:status --store=default --payments --check`. An explicitly selected extension must be installed and active. Test eligible, held and unassigned buyers. Switch methods with different references, return to the original method and verify that each draft belongs to its own method. Submit with required and optional PO policies. Check the native order and the single reservation in the credit journal. Change an approved term while a review is open and verify that the old review is refused.

## Automated checks

From the Magento root with the module installed in `app/code/KramKit/Checkout` and development dependencies present, run the focused tests.

```sh
vendor/bin/phpunit --no-configuration --do-not-cache-result --bootstrap dev/tests/unit/framework/bootstrap.php app/code/KramKit/Checkout/Test/Unit
node --check app/code/KramKit/Checkout/view/frontend/web/js/checkout.js
node --check app/code/KramKit/Checkout/view/frontend/web/js/verification.js
node --test app/code/KramKit/Checkout*/Test/Frontend/*.cjs
php bin/magento kramkit:checkout:status --store=default
```

Append the `Test/Unit` directories for installed adapters and Insights to the PHPUnit command. The 0.6.0 run covered the core, Insights, Mollie, Adyen, Braintree and Adobe Payment Services. It passed 171 PHP tests with 1,382 assertions and 20 JavaScript tests with simulated provider APIs. Checks across the full distribution covered 44 Magento XML schemas, PHP and JavaScript syntax, Magento coding standard errors and 13 Composer manifests.

## Payment verification in 0.6.1

The focused run covered the core, Insights, Mollie, Adyen, Braintree and Adobe Payment Services. It passed 181 PHP tests with 1,648 assertions and 23 JavaScript tests. The standard checkout JavaScript and CSS remain byte-for-byte identical to 0.6.0. The new card verification script is requested only for an Adyen 3D Secure POST.

| Integration | Local evidence | Outstanding merchant sandbox checks |
| --- | --- | --- |
| Adyen 11.5.0 | The native request builder preserved the encrypted test fields, browser data and redirect authentication setting. The return URL included the expected order reference. Chrome submitted the two challenge fields once to a loopback receiver. The native webhook controller accepted signed authorization and capture fixtures and rejected an incorrect mode, missing authentication and a changed amount. Replaying a notification did not trigger a second save. | Run a frictionless payment and an issuer challenge, cancel another, and reconcile a capture and refund against the order. Verify delivery to the HTTPS webhook and processing by the configured cron or queue. |
| Braintree 4.8.0 | Browser-script tests covered nested 3D Secure results, a rejection, a retry, an upgraded nonce and duplicate submission. The PHP SDK generated a signed fraud-review sample. The native Magento controller applied the configured review decision to the matching order. A mismatched signature produced no order update. | Use sandbox Hosted Fields to test 3D Secure success, challenge, refusal and cancellation. Check sale, capture, void and refund in the Control Panel. Where enabled, check delivery of a fraud review or dispute event. Ordinary card payments use the synchronous gateway result. |
| Adobe Payment Services 2.17.1 | The adapter checked the store-specific connector environment. The native status job kept a pending PayPal capture in review, deferred an immediate retry and paid the existing invoice once when the matching capture completed. | Approve a wallet payment with a separate sandbox buyer. Compare the order and capture in the Payment Services report. Verify a cancellation, refund, and pending-payment refresh. The PayPal wallet adapter has no merchant-side 3D Secure card form or separate inbound webhook. |

The tests used synthetic data, temporary signing keys and test doubles for external services and storage. No merchant sandbox transaction, real issuer challenge, provider-to-store webhook delivery or production payment was verified.

### Merchant sandbox access

The two local store views had no configured sandbox merchant credentials. Adobe's connector was unconfigured. Adyen was available only as an isolated test dependency. To complete verification, use a dedicated HTTPS test store with the three official Magento modules, test merchant accounts, a separate PayPal sandbox buyer and the applicable webhook destinations. Confirm the selected store scope and test mode at each provider before placing orders. Keep credentials in the gateway settings or a secrets manager.

For each run, record the store view, method, test order number, currency and amount, provider transaction reference, timestamp and resulting Magento state. Check provider delivery history against Magento processing and reconciliation. Record the outcome after retry or cancellation, and verify that no duplicate order, invoice or charge was created. Keep raw tokens, signatures, payment details and customer data out of test reports.

## Payment coverage in 0.6.0

An isolated Magento Open Source 2.4.9 installation on PHP 8.4.18 ran with Adyen 11.5.0, Braintree 4.8.0 and Adobe Payment Services 2.17.1. Test doubles supplied gateway responses. No external payment or email was sent. The six new codes were checked with synthetic guest and signed-in accounts. The previous eight adapters retain their earlier coverage below.

| Provider | Local acceptance checks |
| --- | --- |
| Adyen | Verified an encrypted test payload, a direct authorization response and the 3D Secure redirect path. Checked iDEAL or Wero, Trustly and TWINT with synthetic method eligibility. Confirmed one-use redirect references and rejection of an unrelated session. |
| Braintree | Verified the native authorization request with nonce, device data, merchant account, 3D Secure requirement and a decimal fraud threshold. The test response produced a processing order. |
| Adobe Payment Services | Verified PayPal order creation, approved status lookup, native authorization, order update and rejection of a different or unapproved reference. |

For each approval page the tests covered refresh, a wrong form key, changed billing address, another session, invalid payment data, refusal, cancellation, switching to an offline payment and returning to standard checkout. Retrying a completed submission created no duplicate order. The CLI flagged incompatible authentication, reCAPTCHA and App Switch settings and passed with the supported configuration restored.

Chrome previews of the Magento-rendered payment pages blocked the provider SDKs. All three showed a failure message, a readable total and a keyboard-accessible change-method control. Card submission stayed disabled. The Adyen script and stylesheet integrity values matched the official extension files.

The checkout entry still loads 5,107 bytes of JavaScript and 10,731 bytes of CSS, byte-for-byte identical to 0.5.0. Across 19 warm guest requests with one product and the three new adapters enabled, the median local HTML response time was 119.2 ms. Entry HTML was 17,244 bytes. The review fragment was 4,819 bytes with eight available methods and no script tags. These measurements exclude real network latency and provider SDKs. The separate Adyen card screen requests the installed extension's 603,691-byte script and 143,047-byte stylesheet before compression.

Before going live, check actual sandbox accounts, supported currencies, issuer challenges, cancellations, provider returns, notifications, capture and refund. Test storefront CSP, asset integrity, payment status transitions and order reconciliation with the production deployment settings.

## Payment coverage in 0.5.0

An isolated Magento installation loaded all eight adapters together. The Admin payment selector and the CLI reported the same 155 codes. These include five direct methods and PayPal Express. The optional adapters account for 149 codes. The browser check used a preview of the Magento-rendered configuration control and covered search, selected values and inheritance. A separate CLI run returned a failing exit code for a selected missing adapter.

The guest checks used synthetic account settings, products, addresses and local responses where a provider service would normally be contacted. Each of the 149 optional codes was selected and submitted with an eligible cart across multiple configurations. A signed-in check repeated one code per adapter with all eight enabled together. The provider modules ran locally. No payment was authorized or captured.

| Adapter | Coverage and last verified step |
| --- | --- |
| Mollie | 20 methods. The payment reference matched a pending order. The remote Methods API was off in this fixture. |
| MultiSafepay | 57 methods across several baskets. The saved token matched the order and the native redirect resolved to the simulated link. Reopening the link resolved to the same payment. |
| PAY. | 32 methods. The local redirect carried the masked guest quote or the account quote reference. The MetJeBank test used provider-side bank selection. |
| Payplug | 8 methods. The official controller redirected to a simulated payment page. An unsuitable phone number hid Bizum and a valid regional mobile enabled it. |
| Paytrail | 1 hosted method. The native payment command received the pending EUR order. A simulated response led to the hosted redirect. |
| QuickPay | 11 methods. Verified order and local gateway redirect. Device-specific checks used browser identifiers. |
| Stripe | 1 hosted method. The connector used simulated API responses. The local redirect worked once in the placing session. A second session could not claim it. |
| Worldline | Hosted Checkout and 18 individual buttons. A simulated product list and hosted service produced a redirect without an early Magento order. |

Repeated submissions of the 130 order-first methods created no duplicate Magento orders. The KramKit redirect references for Stripe, Paytrail and Worldline rejected reuse. The official provider controllers apply their own retry policies. Before deployment, verify real method eligibility, devices, signed callbacks, 3-D Secure, authorization, settlement, cancellation, refunds and recovery with a merchant test account. Leave gateway checks enabled on the actual store.

## Previous regression checks

The 0.4 checkout completed test purchase orders on two store views. After an address edit, the checkout preserved the selected rate and payment when available. Disabling both in the test store triggered a notice. The order used the replacement rate, payment and reviewed total. Magento configuration save checks rejected invalid order questions, unavailable dates, calendar rules and unknown region codes. The saved store view configuration controlled the rendered address order, postcode endpoint, delivery calendar and questions. A blocked date, changed question revision and missing required answer prevented placement. Corrected answers and a note were verified in the physical order record. A virtual order omitted the shipping-only question and calendar.

The isolated database used the optional reporting module’s declarative schema. A checkout reload kept the assigned layout. Repeated reviews and resubmissions counted once. The sample covered both layouts and the report separated two direct submissions from one hosted handoff. This small functional sample does not establish a conversion lift.

Earlier regression checks covered mixed-cart quantity updates, unchanged quantities after a rejected batch, changing terms and stale confirmation. Native image verification covered display, refresh, preserved coupon input and rejected answers. Google tests used synthetic settings for checkbox v2, invisible v2 and v3. Verify successful challenges and the actual content security policy in the merchant environment.

## Storefront acceptance matrix

| Scenario | Expected result |
| --- | --- |
| Empty, expired or changed cart | Magento handles the cart redirect or requires a fresh review. |
| Guest physical order | Address, selected delivery amount, payment method and grand total match the resulting order. |
| Signed-in shopper | Only owned addresses can be selected. A new delivery address survives rate changes. Requested saves create no duplicate and leave existing addresses unchanged. |
| Store pickup | The location has the required address, stock and items. Switching back to shipping clears the pickup association. The saved account address excludes the pickup source. |
| Item changes | Quantity edits reprice the order. Removing the last line returns to the cart. |
| Session review | Reloading a matching review keeps the selected methods. Expiration, changed addresses or a revised cart require fresh confirmation. |
| Optional services | Only an explicit opt-in on a successful direct order can request a subscription. Protected newsletter signup stays on the native form. |
| Virtual-only order | Billing details and payment are shown. There are no delivery rates. |
| Two carriers | The receipt updates after a switch, including the previous amount and difference. |
| Coupon | A valid code adds a discount. Removing it restores the amount. An invalid code shows an error. |
| Terms | A missing mandatory agreement blocks submission. Accepting the displayed terms allows it. |
| Modified form | An invalid country or region, incorrect form key, altered payment choice, stale review or duplicate submission cannot silently create an order. |
| Disabled feature or unresolved order verification | The regular storefront path remains available, and direct posts cannot place a KramKit order. |
| Compact display | The receipt can collapse, all controls remain reachable, and no horizontal scrolling is needed. |

Chrome checks covered the prepared Magento configuration controls, postcode selection by keyboard and pointer, rate changes, the date control, order questions and the visible review area at 375 px. Admin controls were exercised in a local preview. Settings were saved separately through Magento’s configuration service. The server checks used HTTP forms, redirects and database records. The invalid address, missing agreement, invalid form key, changed payment and replay cases created no duplicate order.

## Local measurements for 0.5.0

The default checkout JavaScript (5,107 bytes) and CSS (10,731 bytes) are byte-for-byte identical to 0.4.0. With all eight adapters and their provider extensions enabled, the initial page referenced only those two assets. The payment review with eight hosted methods and one direct method contained no script. Provider pages after redirect are separate.

A local guest request with all eight adapters enabled returned 17,228 bytes of initial HTML. The median time to receive that HTML was 147.39 ms across 16 requests after three warm-ups, with a range of 146.54 to 161.97 ms. The fixture used one item, EUR, a local development server and simulated provider services. The direct-only configuration in a separate run returned 17,224 bytes and a 119.62 ms median. Those runs used different products, currencies and provider configurations. They cannot isolate adapter overhead or predict production speed.

## Historical measurements for 0.4.0

The fixture used one product, a guest session, direct payment settings and no active CAPTCHA, address lookup or store pickup. Both package versions used the same cart, server, Magento configuration, theme and browser session in developer mode. Requests alternated in both directions. The browser test used two warm-up pairs and seven measured pairs of frame navigations. The HTTP test used three warm-up pairs and 40 measured pairs. The figures below describe KramKit Checkout 0.4.0.

| Measurement | Result |
| --- | --- |
| Initial HTML | 17,231 bytes |
| Default module JavaScript | 5,107 bytes |
| External module CSS | 10,731 bytes |
| HTML, JavaScript and CSS combined | 33,069 bytes before compression |
| Estimated gzip size for those three resources | 10,270 bytes at level 9 |
| Optional Google verification adapter | 3,801 bytes before compression |
| Optional local postcode lookup | 4,585 bytes before compression |
| Optional pickup filter | 1,791 bytes before compression |
| Median time to receive the checkout HTML | 297.8 ms over 40 requests |
| Range of observed HTML response times | 248 to 401 ms |
| First contentful paint in the test frame | 404 ms |
| Browser load event in the test frame | 441 ms |

For comparison, KramKit Checkout 0.3.0 delivered 22,936 bytes of HTML and 38,402 bytes in total before compression. The earlier version recorded a 293.3 ms median HTML response, a 404 ms median first contentful paint and a 444 ms median load event. The new release reduced the uncompressed total by 13.9%. The observed timing differences are small relative to the variation between runs.

The byte counts exclude HTTP headers, product images, redirects, third-party scripts and the confirmation page. The default checkout requires no framework download or initial JavaScript data fetch. Optional adapters load only for the corresponding store features. A separate five-load run on the same machine produced a 440 ms median first contentful paint and a 488 ms load event. These local runs illustrate variation under changing system load.

## Performance checks

Measure the same cart, currency, customer state and store with warm caches. Compare the HTML response at the checkout entry with the store's regular checkout using the standard query flag. Alternate the order of requests. Record the median elapsed time and response size separately. Measure module JavaScript and CSS assets as well. A server response measurement does not establish a shopper's time to interact or a conversion improvement.

For a real rollout, measure mobile devices, cold and warm caches, product images, carrier latency, regional tax rules and the complete checkout-to-confirmation flow. Monitor checkout failures, successful orders and the share of shoppers who switch to regular checkout. Recheck after changes to carriers, consent rules, payment availability or checkout extensions.
