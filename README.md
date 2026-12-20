# Harbour House Manor — Direct Room Booking WordPress Plugin

A lightweight, high-trust boutique hotel direct-booking plugin for **WordPress + Elementor**, engineered to deploy cleanly on **Wasmer Free WordPress Hosting** (PHP/WASIX + managed MySQL).

## What’s Included in `hh-room-booking-v2.zip`

- **Hardened Core (`hh-room-booking/hh-room-booking.php`)**
  - `hh_room` Custom Post Type (REST/Gutenberg/Elementor enabled) with 5 registered meta fields:
    - Nightly rate in GBP (`_hh_nightly_rate`)
    - Location (`_hh_location`: `cotswolds` / `london`)
    - Max guests (`_hh_max_guests`)
    - Room area in sq m (`_hh_area_sqm`)
    - Key amenity badge (`_hh_amenity_badge`)
  - Auto-seeds 6 Harbour House Manor suites (3 Cotswolds, 3 London) on first activation.
  - `hh_booking` private Custom Post Type + **Room Bookings** WP Admin queue with capability checks, nonced **Confirm / Cancel** actions, nights, and server-calculated estimated total.
  - Strict server-side validation: `wp_unslash()` + `wp_verify_nonce()`, honeypot spam trap, ISO date parsing, check-in ≥ today, check-out > check-in (1–60 nights), guest-capacity enforcement, and server-side rate × nights calculation.
  - Clean activation, deactivation, and `uninstall.php` hooks.
- **Shortcodes & Responsive Assets (`assets/hh-booking.css`, `assets/hh-booking.js`)**
  - `[hh_room_booking]` — Direct booking request form with live JS total-price estimate (`nights × nightly_rate`), ~15% direct-savings estimate, and dynamic check-out date & guest limits.
  - `[hh_rooms_grid]` — Filterable Suites Grid (`All` / `Cotswolds` / `London`) with **Select Suite** buttons that pre-fill `[hh_room_booking]` and smoothly scroll to the form.
  - `[hh_quick_calculator]` — Hero Quick Booking Calculator card that hands off suite, dates, and guests straight into `[hh_room_booking]`.
  - `[hh_faq]` — Expandable "Answers Before You Book" FAQ accordion.
  - `[hh_manor_landing]` — Complete 9-section Harbour House Manor landing page (Utility bar + sticky header, Dual-CTA Hero + Quick Calculator, 4-card trust strip, Filterable Suites Grid, Owner quote & hospitality promise, 3 verified Guest Reviews, FAQ accordion, Locations + Booking Form, and Footer).
- **SEO & AI-Search Structured Data (`wp_head`)**
  - Outputs a unified `@graph` JSON-LD payload containing `Hotel`, dynamic `HotelRoom` entries (pulled from published `hh_room` posts), and `FAQPage` matching the rendered FAQ items.

---

## Design System Tokens

| Token | Value | Usage |
| --- | --- | --- |
| `--hh-bg` | `#FAF8F4` | Page background |
| `--hh-surface` | `#FFFFFF` | Cards & form surfaces |
| `--hh-surface-alt` | `#F2EEE7` | Alternate section bands |
| `--hh-ink` | `#1A2421` | Primary headings & body text |
| `--hh-muted` | `#52605B` | Secondary copy & labels |
| `--hh-accent` | `#1F4E46` | Primary CTAs & active chips |
| `--hh-accent-dark` | `#153832` | CTA hover & utility bar |
| `--hh-gold` | `#B08D57` | Eyebrows, stars & accents |
| `--hh-gold-soft` | `#F3ECDF` | Live estimate & amenity pills |
| `--hh-border` | `#E2DCD2` | Card & input borders |
| Headings | `Cormorant Garamond` | Serif display & section headings |
| Body | `Inter` | Clean sans-serif UI & body copy |

---

## Step-by-Step Deployment Guide

### 1. Provision WordPress on Wasmer Free Hosting

1. Sign in to [Wasmer Edge](https://wasmer.io/) and click **Create App → WordPress** (uses PHP/WASIX + managed MySQL).
2. Choose an app name (e.g., `harbour-house-manor`) and complete the WordPress installer (`wp-admin` username, strong password, and site title **Harbour House Manor**).
3. In WP Admin → **Settings → Permalinks**, select **Post name** and click **Save Changes** (ensures `/suites/` and Elementor URLs work cleanly).
4. In WP Admin → **Settings → General**, set your **Timezone** to `London` (`Europe/London`) so date validation matches UK check-in dates.

### 2. Upload & Activate `hh-room-booking-v2.zip`

1. In WP Admin, go to **Plugins → Add New Plugin → Upload Plugin**.
2. Select `hh-room-booking-v2.zip` and click **Install Now → Activate Plugin**.
3. On activation, the plugin automatically registers **Hotel Rooms** and **Room Bookings** and seeds the 6 default Harbour House Manor suites.
4. Go to **Hotel Rooms** in the left sidebar to edit rates, locations, descriptions, or upload featured photography for each suite.

### 3. Install Hello Elementor & Elementor

1. Go to **Appearance → Themes → Add New**, search for **Hello Elementor**, install, and activate it.
2. Go to **Plugins → Add New**, search for **Elementor**, install, and activate it.
3. Open **Elementor → Site Settings**:
   - **Global Colors**: Add Primary `#1F4E46`, Secondary `#B08D57`, Text `#1A2421`, Accent `#153832`, Background `#FAF8F4`.
   - **Global Fonts**: Set Primary/Secondary headings to `Cormorant Garamond` and Body/Accent to `Inter`.

### 4. Elementor Page Setup

Create a new page (**Pages → Add New**), title it **Home**, and click **Edit with Elementor**. In the bottom-left **Page Settings (gear icon)**, set **Page Layout** to **Elementor Canvas** (recommended) or **Elementor Full Width**.

#### Option A — Turnkey 9-Section Page (Fastest)
1. Drag a single **Shortcode** widget onto the canvas.
2. Paste `[hh_manor_landing]` and click **Publish**.
3. Go to **Settings → Reading**, set **Your homepage displays** to **A static page → Home**, and save.

#### Option B — Custom Section-by-Section Elementor Build
Build your custom Elementor containers for the 9 sections and drop the modular shortcodes where needed:
1. **Utility Bar + Sticky Header**: Elementor Top Bar + Nav Menu + `Book a Room` button linking to `#hh-booking-form`.
2. **Dual-CTA Hero + Quick Calculator**: Two-column container — left column with `Cormorant Garamond` H1 + `"Explore Suites & Rates"` (`#hh-suites`) + `"Meet the Owner"` (`#hh-owner`); right column with Shortcode widget `[hh_quick_calculator]`.
3. **4-Card Trust Strip**: 4-column Elementor Icon/Counter cards (`Since 2016`, `2 Locations`, `4.9/5 Rating`, `~15% Saved Direct`).
4. **Filterable Suites Grid**: Container with CSS ID `hh-suites` containing Shortcode widget `[hh_rooms_grid]`.
5. **Owner Quote & Hospitality Promise**: Two-column `#F2EEE7` band.
6. **Guest Reviews Grid**: 3-column verified review cards.
7. **FAQ Accordion**: Container with CSS ID `hh-faq` containing Shortcode widget `[hh_faq]`.
8. **Locations + Booking Form**: Two-column container — left column with Cotswolds & London address cards; right column with Shortcode widget `[hh_room_booking]`.
9. **Footer**: Privacy Policy, Cancellation Policy, and Terms & Conditions links.

> **Tip:** If Elementor already loads `Cormorant Garamond` and `Inter`, you can disable duplicate font loading in the plugin via:
> ```php
> add_filter('hh_room_booking_load_google_fonts', '__return_false');
> ```

### 5. Configure WP Mail SMTP (Required on Wasmer)

Cloud/WASIX PHP environments do not run a local `sendmail` binary, so `wp_mail()` needs an SMTP provider to deliver booking notifications to the hotel owner and guests:

1. In WP Admin → **Plugins → Add New**, install and activate **WP Mail SMTP**.
2. Choose a free transactional mailer such as **Brevo** (300 emails/day free), **Resend**, or **Google / Gmail SMTP**.
3. Enter your **From Email** (e.g., `concierge@yourdomain.co.uk`), **From Name** (`Harbour House Manor`), and API/SMTP credentials.
4. Go to **WP Mail SMTP → Tools → Email Test** and send a test email to confirm delivery.
5. Submit a test booking on the live `[hh_room_booking]` form and verify:
   - The booking appears under **WP Admin → Room Bookings** with nights and estimated total.
   - Both the admin email and guest email arrive.
   - Clicking **Confirm** or **Cancel** updates the status cleanly.

### 6. Verify SEO & JSON-LD Structured Data

1. View the homepage source and locate `<!-- Harbour House Manor Structured Data (Hotel + HotelRoom + FAQPage) -->`.
2. Paste your live URL into [Google Rich Results Test](https://search.google.com/test/rich-results) or [Schema Markup Validator](https://validator.schema.org/) to verify the `Hotel`, `HotelRoom`, and `FAQPage` entities.

---

## Non-Tech Owner Handoff Guide (Multi-Page Elementor Site)

Once **Elementor** and **Harbour House Room Booking v2.2.0** are active:

1. Go to **WP Admin → Room Bookings** and click **Build 7-Page Editable Elementor Site + Shared Header & Footer (1-Click)**.
2. This automatically creates:
   - **2 Shared Global Templates** (updates apply to *every* page automatically — no Elementor Pro required):
     - **Harbour House — Global Header** (utility bar, brand logo, Facilities hover-preview navbar, and `Book a Room` CTA)
     - **Harbour House — Global Footer** (brand copy, copyright, and page/policy links)
   - **7 Fully Editable Elementor Pages:**
     - **Home** (`/`) — Dual-CTA Hero, live Quick Booking Calculator, 4-card trust strip, and section cards
     - **Suites & Rates** (`/suites-rates/`) — Filterable Cotswolds / London suite grid (`Select Suite` pre-fills `/book/`)
     - **Facilities** (`/facilities/`) — Visual 6-facility showcase grid
     - **Our Story** (`/our-story/`) — Proprietor note & Direct Hospitality Promise
     - **Guest Reviews** (`/guest-reviews/`) — Verified guest review cards
     - **FAQs** (`/faqs/`) — Expandable "Answers Before You Book" accordion
     - **Locations & Book** (`/book/`) — Cotswolds & London address cards + full Direct Booking Request form

### Everyday Edits (No Code Needed)
- **Edit any page's text, photos, or layout:** Open **WP Admin → Room Bookings** (or **Pages → All Pages**) → click the page link to open it in **Elementor**, click any text/photo to edit, and click **Publish**.
- **Edit the site-wide Header or Footer once:** Click **Edit Global Header** or **Edit Global Footer** inside **WP Admin → Room Bookings** (or **Templates → Saved Templates**).
- **Update room prices, max guests, or photos:** Go to **WP Admin → Hotel Rooms**, click any suite, edit **Room Details & Pricing**, and click **Update** — rates update automatically across `/suites-rates/`, the Quick Calculator, `/book/`, and SEO JSON-LD.
- **Confirm or cancel guest bookings:** Go to **WP Admin → Room Bookings** and click **Confirm** or **Cancel**.

---

## Local Verification Commands

```powershell
# Lint plugin PHP files
php -l hh-room-booking/hh-room-booking.php
php -l hh-room-booking/uninstall.php
```
