---
name: content-publishing
description: "Use when building the public website content features of the 4Stone API: product pages, research reports, newsletters, fact sheets, financial-literacy articles, investment advice, PDF uploads and downloads, share links, the admin content workflow (draft/review/publish/schedule), and the public calculators (investment projection, amortisation). Triggers on: product page, research, newsletter, fact sheet, article, CMS, publish, PDF download, share, calculator."
---

# Content publishing

The background is in `docs/technical-spec.md` §4.1. The client wants every document **readable on the page (HTML)** and **downloadable as PDF**, with a **Share** action (WhatsApp, copy link). Users should stay on the site.

## Model

- `products`: flexible per product, because a mutual fund and a discretionary mandate have different structures. Columns: `slug`, `name`, `category` (`ProductCategoryEnum`), `summary`, `body` (sanitised rich HTML or structured blocks JSON), `key_facts` (JSON list of label/value pairs), `risk_level`, `min_investment` (kobo), `pdf_path`, `status` (`ProductStatusEnum`: `DRAFT`, `PENDING_APPROVAL`, `LIVE`, `CLOSED`), `sec_approval_ref`, `is_open_for_subscription`.
- `content_items`: `type` (`ContentTypeEnum`: `RESEARCH`, `NEWSLETTER`, `FACT_SHEET`, `ARTICLE`, `INVESTMENT_ADVICE`), `title`, `slug`, `excerpt`, `body`, `pdf_path`, `cover_image`, `status`, `published_at`, `author_id`, plus SEO fields.

## Rules

- **Publishing workflow:** `DRAFT → IN_REVIEW → PUBLISHED` (or scheduled through `published_at`), with an optional review by a second editor. Public endpoints return only `PUBLISHED` items whose `published_at` ≤ now.
- **Sanitise** rich HTML on write with an allow-list (no scripts, no inline event handlers, no `style` attributes). The frontend renders it as trusted content only because it was sanitised on the server.
- **PDFs:** store them on a public disk/CDN path for public content. Validate the MIME type by magic bytes and cap the size. `GET content/{slug}/download` streams the file with `Content-Disposition` and increments a download counter on a queue (no write on the request path).
- **Sharing:** every item has a stable canonical URL plus Open Graph and Twitter meta fields, so WhatsApp and social previews render. The API returns `share_url`; the frontend builds `https://wa.me/?text=` links from it.
- **Caching:** cache public lists and detail responses (tagged cache), and clear them on publish or update. Lists are paginated and filterable by type, category, and date.
- **Calculators:** stateless endpoints that take kobo and rates, use `bcmath` (see `money-and-ledger`), never persist inputs, and return `disclaimer` text in the payload. Throttle them as public endpoints.
- A product that is `LIVE` but `is_open_for_subscription = false` is readable but shows no "Invest" action. Return a flag so the frontend can decide what to render.
