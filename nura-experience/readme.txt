=== NURA Experience ===
Contributors: NURA
Requires at least: 6.2
Requires PHP: 7.4
WC requires at least: 8.0
Stable tag: 1.46.0
License: GPLv2 or later

NURA's three exclusive features for a luxury wig store.

== What it adds ==
1. AI Wig Finder  -> shortcode [nura_ai_wig_finder]
   A quiz (face shape, skin tone, lifestyle, budget) + optional selfie upload that
   recommends WooCommerce products. Works out of the box with a transparent
   rule-based recommender. To upgrade to REAL face-shape vision AI, set an API
   endpoint + key under Settings > NURA Experience; the value is passed through the
   'nurax_face_analysis' PHP filter so you can call your provider and return a
   detected face shape before matching.

2. Virtual Try-On -> shortcode [nura_virtual_tryon]  (also adds a "Try it on" button on products)
   Upload a photo and preview a wig image over it (drag to position, size + blend
   sliders). This is a client-side MVP. For auto-aligned, face-tracked try-on,
   attach a provider via a global JS function `window.nuraxTryonProvider` (e.g.
   MediaPipe FaceMesh, Banuba, or a custom model). The UI stays identical.

3. The NURA Circle -> shortcode [nura_circle_portal] + WooCommerce My Account tabs
   Adds "The NURA Circle", "Care Schedule" and "Warranty Certificates" tabs to the
   customer account. Awards Radiance Points on completed orders (1 pt / KES 100),
   auto-computes wash & revamp reminders, and issues a warranty/provenance
   certificate number per purchased item. VIP membership flag + price is configurable.

== Honest scope note ==
The recommender, try-on overlay and portal are fully functional MVPs with clean
extension points. True computer-vision face analysis and auto-aligned AR try-on
require a third-party vision service or model and an API key/subscription — this
plugin is built to plug those in, not to ship a trained model.

== WhatsApp order pop-up (1.43.0) ==
An "Order on WhatsApp" pop-up form on every page: product page (under add to
cart, uses the chosen variation), every product card, and "Order whole cart on
WhatsApp" on the cart page. Kenyan phone check, delivery area or pick-up,
payment preference, order reference NURA-YYMMDD-XXXX and a neatly formatted
WhatsApp message. Every order is saved under WooCommerce > WhatsApp Orders.
Destination number: Settings > NURA Experience > "WhatsApp link or number"
(falls back to the Customizer WhatsApp link).

== Changelog ==
= 1.46.0 =
* Order pop-up: Full name, Phone, County (all 47 counties) and Town are now required for every order; estate / street is optional. County and town are included in the WhatsApp message and saved with each order.

= 1.45.0 =
* Fix: Order on WhatsApp buttons went straight to WhatsApp because the pop-up script ran before the pop-up markup was on the page. The pop-up now loads first and the script waits for the page.

= 1.44.0 =
* Redesigned WhatsApp order pop-up: 3-step progress (Your details, Send on WhatsApp, We confirm & deliver), product card with category, sale price and quantity, +254 phone field, delivery / pick-up and payment option cards, sticky total and Send order button, clearer success screen.

= 1.43.0 =
* Professional WhatsApp order pop-up (product page, product cards, whole cart) and WooCommerce > WhatsApp Orders admin list.

= 1.148.1 =
* Staff sign-in: the "Prove your humanity" answer box (Jetpack's brute-force maths check) is now full-size and readable - 120px wide, 48px high, larger digits, no number arrows, number keypad on phones. The check itself is unchanged.

