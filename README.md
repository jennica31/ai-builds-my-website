# AI Builds My Website

An AI-powered, fact-verified website generation platform built for the Full Stack Development Internship Assignment at **Websites.co.in**.

## Problem Statement

Small and local businesses often have scattered information across PDF menus/brochures, photos, Google Business listings, social links, and websites. Generic AI website builders hallucinate phone numbers, prices, opening hours, testimonials, and awards. **AI Builds My Website** solves this by collecting multi-source inputs, performing real grounded web research, attributing every extracted fact to its source, detecting conflicts and missing information for owner confirmation, and generating an editable, category-tailored website that can be published to a unique public URL.

## Core Principle

**Never invent business facts.** Unverified, uncertain, missing, or conflicting facts are surfaced to the owner for confirmation before they can be published.

## Implemented Features

- **Authentication & Multi-Tenant Ownership**: Registration, login, logout, session security, and Laravel Policies (`BusinessPolicy`, `WebsitePolicy`) ensuring users only access their own records.
- **Real Database-Driven Dashboard**: Total businesses, generated websites, published sites, draft sites, and recent projects queried directly from MySQL/MariaDB.
- **3-Step Business Information Wizard**: Save-and-resume partial progress for Basic Details, Online Presence (Instagram, Facebook, LinkedIn, Google Business, other links), and File Uploads.
- **Private Storage & File Extraction (`PdfExtractionService`, `ImageAnalysisService`)**:
  - PDF parsing via `smalot/pdfparser`, handling invalid/corrupt PDFs, unsupported extensions, and scanned/empty PDFs (with Gemini multimodal fallback when configured).
  - Image storage preserving original filenames (`local` private disk), optional Gemini Vision inspection marked strictly as unverified observations, and owner approval controls. Private PDFs are never exposed via public URLs.
- **Link Processing & Real Web Research (`WebResearchService`, `UrlSafetyService`)**:
  - SSRF-protected HTTP fetching (blocks localhost, loopback, private/reserved IPs, and unsafe redirects).
  - Respects social media login walls/anti-bot restrictions without bypassing them, marking blocked sources honestly and prompting manual input.
  - Real web searching via Google Gemini `google_search` grounding (`GeminiService::searchBusinessOnWeb`) with **Business Identity Matching** (`verifyBusinessIdentity`) to prevent associating same-name businesses from other cities/categories.
- **Fact Verification & Conflict Resolution (`FactVerificationService`)**:
  - Source-attributed facts (`extracted_facts` linked to `business_sources`).
  - Automatic cross-source conflict detection (`source_conflicts`) for phone numbers, emails, addresses, hours, prices, and names.
  - Missing / Uncertain / Conflicting / Verified readiness checklist.
- **Category-Tailored AI Website Generation (`WebsiteGenerationService`)**:
  - Structured JSON generation via Gemini rendered safely through escaped Blade templates (no executable AI HTML).
  - Distinct blueprints for `restaurant`, `salon`, `it_company`, `coaching_centre`, and `general` categories.
- **Website Builder, Section Regeneration & Version History (`WebsiteBuilderController`, `SectionRegenerationService`)**:
  - Live preview iframe, responsive Desktop/Tablet/Mobile preview toggle, theme customization, section visibility toggles, and manual section editing.
  - Single-section AI regeneration with **Preview / Accept / Reject / Retry**, saving previous content to `website_versions` before replacing and refusing requests for unverified facts.
  - Full version history with one-click restore.
- **Public Publishing (`WebsitePublishController`, `PublicSiteController`)**:
  - Unique slug generation & collision handling (`/sites/{slug}`), pre-publish conflict/completeness validation, publish/unpublish lifecycle, `publications` audit log, and strict 404 privacy for draft/unpublished sites.

## Technology Stack

- **Backend**: PHP 8.2, Laravel 12, Eloquent ORM, Policies, Form Requests, Rate Limiting
- **Database**: MySQL / MariaDB (`10.4.32-MariaDB` verified locally)
- **Frontend**: Laravel Blade, Tailwind CSS, vanilla JavaScript
- **PDF Parsing**: `smalot/pdfparser`
- **AI & Web Search**: Google Gemini API (`generateContent`, multimodal vision/PDF, and `google_search` grounding)

## Architecture

- `app/Services/` — Core domain services (`GeminiService`, `UrlSafetyService`, `PdfExtractionService`, `ImageAnalysisService`, `WebResearchService`, `BusinessFactExtractionService`, `FactVerificationService`, `WebsiteGenerationService`, `SectionRegenerationService`, `WebsitePublishingService`).
- `app/Http/Controllers/` — Thin controllers delegating to services and Form Requests.
- `app/Policies/` — Ownership authorization (`BusinessPolicy`, `WebsitePolicy`).
- `database/migrations/` — 9 normalized domain tables (`businesses`, `business_sources`, `business_files`, `extracted_facts`, `source_conflicts`, `websites`, `website_sections`, `website_versions`, `publications`) + Laravel auth/cache/job tables.

## Requirements

- PHP 8.2+ with `pdo_mysql`, `openssl`, `curl`, `mbstring`, `fileinfo`, `xml`, `zip`, `gd`
- Composer 2.x
- MySQL 8+ or MariaDB 10.4+
- Node.js 18+ and npm
- Google Gemini API key (`GEMINI_API_KEY`)

## Installation & Database Setup

```bash
composer install
npm install
cp .env.example .env
php artisan key:generate
```

Create the MySQL/MariaDB databases (e.g. `ai_builds_my_website` and `ai_builds_my_website_testing`), update `DB_*` in `.env`, then run migrations:

```bash
php artisan migrate
```

## Gemini API & Web Search Configuration

Add your Google Gemini API key to `.env`:

```env
GEMINI_API_KEY=your_actual_gemini_api_key
GEMINI_MODEL=gemini-3.5-flash-lite
GEMINI_VISION_MODEL=gemini-3.5-flash-lite
GEMINI_SEARCH_MODEL=gemini-3.5-flash-lite
WEB_SEARCH_PROVIDER=tavily
TAVILY_API_KEY=your_free_tavily_api_key
TAVILY_SEARCH_DEPTH=basic
TAVILY_MAX_RESULTS=5
```

Web search uses the free-tier **Tavily Search API** (`1,000` free credits/month, no credit card required) by default (`WEB_SEARCH_PROVIDER=tavily`), preserving Gemini for AI extraction, Vision, website generation, and section regeneration. Never commit `.env`.

## Running the Application

1. Build frontend assets:
   ```bash
   npm run build
   ```
2. Start MariaDB/MySQL and the Laravel server:
   ```bash
   php artisan serve
   ```
3. Open `http://127.0.0.1:8000`.

## Running Tests

Ensure `ai_builds_my_website_testing` exists in MySQL/MariaDB (configured in `phpunit.xml`):

```bash
php artisan test
```

Automated tests run against real MariaDB migrations and mock external HTTP/Gemini API calls via `Http::fake()`. Live Gemini integration requires setting `GEMINI_API_KEY` in `.env` and testing through the UI workflow.

## Website Generation & Publishing Workflow

1. Register/sign in and click **Create New Website**.
2. Complete Step 1 (Basic Details), Step 2 (Online Presence), and Step 3 (Upload PDFs & Images; approve images for website use).
3. Open **Research & Verification**, run **Web Research & Link Check**, resolve any flagged conflicts, and confirm or add missing facts.
4. Click **Proceed to Website Generation**, select a category blueprint, and click **Generate Website with Gemini AI**.
5. Use the **Website Builder** and **Edit / AI** section editor to refine copy, customize theme colors, or regenerate individual sections.
6. Open **Publish Management**, verify the pre-publish checklist, customize the slug if desired, and click **Publish Website Now** to serve at `/sites/{slug}`.

## Screenshots

- *(Add screenshots of Dashboard, Verification & Conflict Resolution, Website Builder, Section Regeneration Preview, and Published Site here prior to final submission.)*

## Demo Materials & Video

- Demo Guide & Sample Files: [`demo/DEMO_GUIDE.md`](demo/DEMO_GUIDE.md)
- Demo Video Link: *(Add unlisted YouTube / Drive link after recording your 5-minute walkthrough.)*

## Known Limitations

- Social media platforms (Instagram, Facebook, LinkedIn) and Google Maps frequently block automated unauthenticated server requests; these are intentionally reported as `blocked`/`partial` rather than bypassed.
- Scanned PDFs larger than 4 MB or without selectable text cannot be parsed locally without an external OCR binary when `GEMINI_API_KEY` is absent.
- Live AI generation and grounded web search require an active `GEMINI_API_KEY` with quota.
