# Architectural & Engineering Decisions (`DECISIONS.md`)

## 1. Framework & Database Selection (Laravel 12 + MariaDB 10.4 / MySQL)
- **Laravel 12 (PHP 8.2.12)**: Selected for clean MVC + Service-Oriented Architecture, built-in Eloquent ORM, Form Requests, Policies, CSRF protection, rate limiting, and session authentication without external auth bloat.
- **MariaDB 10.4.32 (Local XAMPP MySQL-Compatible Server)**: Local environment provides XAMPP's `10.4.32-MariaDB` rather than standalone MySQL 8. Using `utf8mb4_unicode_ci` collation and standard JSON/text columns ensures full compatibility with both MySQL 8 and MariaDB 10.4+.
- **Normalized 9-Table Domain Schema**: Separates `businesses`, `business_sources`, `business_files`, `extracted_facts`, `source_conflicts`, `websites`, `website_sections`, `website_versions`, and `publications` so every fact is traceable to its origin and every website edit/regeneration is auditable and restorable.

## 2. AI Provider & Prompt Engineering (`GeminiService`)
- **Google Gemini REST API (`generateContent`)**: Used for multimodal document/image inspection, fact extraction, identity matching, website JSON generation, single-section regeneration, and live `google_search` grounding.
- **API Key Hygiene**: Sent via `x-goog-api-key` HTTP header rather than query parameters to prevent accidental exposure in URL logs.
- **Web Search Provider (`TavilySearchService` + `WebResearchService`)**: Uses **Tavily Search API** (`WEB_SEARCH_PROVIDER=tavily`, free tier of 1,000 basic credits/month with no credit card) instead of Gemini `google_search` grounding (which hit HTTP 429 quota limits on free-tier Gemini keys), returning structured citations (`url`, `title`, `snippet`) into `business_sources` before running Gemini identity verification and fact extraction.
- **Prompt Injection Defense**: Every prompt enforces system instructions treating uploaded documents and external web pages as untrusted data, never executable instructions.

## 3. PDF Extraction & Image Handling
- **`smalot/pdfparser`**: Pure-PHP PDF parser chosen because it runs reliably on Windows/shared PHP hosting without native `pdftotext` binaries.
- **Scanned / Empty PDF Handling**: Files with fewer than 30 meaningful alphanumeric characters are flagged as `scanned_or_empty` and attempted via Gemini inline PDF vision (up to 4 MB) when configured; otherwise the owner is prompted to upload a searchable PDF or enter details manually.
- **Private vs. Public Storage Separation**: All uploaded files are stored on Laravel's `local` private disk (`storage/app/private/...`) with original filenames preserved in MySQL. Private PDFs are never served publicly. Images are served publicly via `/sites/{slug}/media/{file}` **only** when the website is `published` and the owner explicitly marked `approved_for_website = true`.

## 4. Web Research & Social Media Limitations
- **SSRF Protection (`UrlSafetyService`)**: Validates schemes (`http`/`https`), blocks localhost/internal hostnames and private/loopback/link-local IP ranges (`127.0.0.0/8`, `10.0.0.0/8`, `172.16.0.0/12`, `192.168.0.0/16`, `169.254.0.0/16`, `::1`), and manually re-validates redirect targets.
- **Platform Restrictions Respected**: Social media platforms and Google Maps often return 401/403/429 or login walls to automated HTTP requests. Rather than bypassing anti-bot protections, `WebResearchService` honestly marks those sources `blocked` or `partial` and asks the owner for manual entry or supporting uploads.
- **Duplicate Business Name Protection**: `GeminiService::verifyBusinessIdentity()` checks city, category, address, and website before associating web search or external webpage content with a business.

## 5. Fact Verification & Conflict Resolution
- **Cross-Source Comparison (`FactVerificationService`)**: Compares normalized phone numbers, emails, addresses, hours, prices, and names across distinct sources. Disagreements create `source_conflicts` records showing all conflicting values and their sources, blocking website generation/publishing until resolved by the owner.

## 6. Website Rendering & Publishing Architecture
- **Structured JSON + Escaped Blade Components**: AI generates structured section JSON validated and sanitized server-side (`WebsiteGenerationService::sanitizeSectionContent`), rendered through Blade templates (`resources/views/sites/show.blade.php`) with standard `{{ }}` escaping—preventing XSS and arbitrary AI HTML execution.
- **Single-Section Regeneration**: Updates only `pending_regeneration_json` on the targeted `WebsiteSection`. Accepting saves a full `WebsiteVersion` snapshot before replacing content; requests for unverified facts return a verification prompt without fabricating claims.

## 7. Frontend Asset Pipeline Adjustment (Windows Smart App Control)
- During local setup, Windows Application Control (`ERR_DLOPEN_FAILED`) blocked unsigned native `.node` binary addons (`rollup-win32-x64-msvc.node`) required by Vite/Tailwind v4.
- **Smallest Compatible Adjustment**: Replaced Vite native bundling with pure-JavaScript `tailwindcss@3` + `postcss` + `autoprefixer` via `scripts/build-assets.mjs`, generating standard `public/build/manifest.json` and hashed CSS/JS assets compatible with Laravel's `@vite` Blade directive.

## 8. Implemented vs. Planned Features

### Implemented (Working End-to-End)
- Authentication, ownership policies, and real MySQL/MariaDB dashboard
- 3-step save-and-resume business wizard + private file management
- PDF parsing, image storage & Vision observation support
- SSRF-safe link retrieval, Gemini grounded web search, identity matching
- Fact extraction, cross-source conflict detection, missing-info tracker, owner resolution
- Category-tailored AI website generation, builder, theme editor, section editor
- Single-section AI regeneration (Preview / Accept / Reject / Retry) & version history restore
- Public publishing (`/sites/{slug}`), unpublishing, slug collision checks, publication audit log
- 21 automated PHPUnit unit & feature tests against real MariaDB (`ai_builds_my_website_testing`)

### Planned / Future Improvements
- Asynchronous queue workers (`php artisan queue:work`) with live polling/progress UI for large multi-file/research jobs
- Custom domain mapping (`CNAME`) and automated SSL provisioning beyond `/sites/{slug}`
- Multi-page route support (e.g., `/sites/{slug}/menu`) in addition to single-page section navigation
- Rich drag-and-drop section reordering in the builder UI

