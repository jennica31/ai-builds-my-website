# 5-Minute Demo Guide & Sample Businesses

> **Disclaimer:** The two demonstration business profiles and sample files below are illustrative demonstration inputs only. Generated demonstration sites must be labeled clearly and do not imply official endorsement by any real business.

---

## Demo Setup Checklist (Before Recording)

1. Ensure XAMPP MariaDB is running and migrations are applied (`php artisan migrate`).
2. Ensure `GEMINI_API_KEY` is set in `.env` so live Gemini AI extraction, grounded web search, website generation, and section regeneration run against the real Gemini API.
3. Start the app (`php artisan serve`) and open `http://127.0.0.1:8000`.
4. Sample input files are located in `demo/samples/`:
   - Restaurant PDF Menu: `demo/samples/restaurant-menu-sample.pdf`
   - Restaurant Dish Photo: `demo/samples/restaurant-dish-sample.png`
   - IT Company Brochure PDF: `demo/samples/it-services-brochure-sample.pdf`
   - IT Workspace Photo: `demo/samples/it-workspace-sample.png`

---

## Business 1: Restaurant (With PDF Menu, Photo & Phone Conflict)

1. **Register / Login** and click **+ Create New Website**.
2. **Step 1 (Basic Details)**:
   - Business Name: `Deccan Spice Kitchen`
   - City: `Pune`
   - Category: `Restaurant`
   - Phone: `+91 98230 11223` *(intentionally different from the PDF phone `+91 98230 99887` to demonstrate live conflict detection!)*
   - Email: `hello@deccanspice.example`
   - Address: `Shop 4, FC Road, Shivajinagar, Pune`
3. **Step 2 (Online Presence)**:
   - Add an Instagram URL (e.g., `https://instagram.com/deccanspice.demo`) to demonstrate honest blocked-source handling when Instagram blocks unauthenticated scraping.
4. **Step 3 (File Uploads)**:
   - Upload `demo/samples/restaurant-menu-sample.pdf` as **Price List / Menu**.
   - Upload `demo/samples/restaurant-dish-sample.png` as **Product Photograph** (approve for website).
5. **Research & Verification**:
   - Run **Web Research & Link Check** (shows real Gemini grounded search + blocked Instagram handled safely).
   - Show the **Conflicting Information Detected** alert comparing the Owner Form phone (`+91 98230 11223`) vs. the PDF Menu phone (`+91 98230 99887`). Resolve it in favor of one source.
   - Verify extracted menu prices and opening hours.
6. **Generate & Edit**:
   - Generate using the **Restaurant** blueprint (`Home`, `About Us`, `Menu & Offerings`, `Gallery`, `Visit & Contact`).
   - Open `About Us` -> click **Edit / AI**, test **Regenerate Section** with instruction `"Emphasize freshly prepared Pune dining"`, preview side-by-side, and click **Accept & Save Version**.
   - Also demonstrate requesting an unverified claim (e.g., `"Add 5-star awards and 20% discount"`) to show the AI refusing to fabricate unverified facts.
7. **Publish**:
   - Open **Publish Management**, publish to `/sites/deccan-spice-kitchen`, open in a private/incognito tab (no login required), then verify MySQL persistence & unpublish/republish.

---

## Business 2: IT Services Company (With Services & Pricing Brochure)

1. Return to **Dashboard** (show updated real DB counts) and click **+ Create New Website**.
2. **Step 1**:
   - Business Name: `Webcraft Systems`
   - City: `Mumbai`
   - Category: `IT Company`
   - Phone: `+91 98190 55443`
   - Email: `solutions@webcraftsystems.example`
   - Address: `Unit 208, Andheri East, Mumbai`
3. **Step 3**:
   - Upload `demo/samples/it-services-brochure-sample.pdf` as **Business Brochure**.
   - Upload `demo/samples/it-workspace-sample.png` as **Service Photograph** (approve for website).
4. **Verify & Generate**:
   - Confirm extracted IT services and pricing tiers in **Research & Verification**.
   - Generate using the **IT Company** blueprint (`Home`, `About Us`, `Services`, `Work & Capabilities`, `Technologies`, `Contact Us`) — demonstrating category-adaptive section selection distinct from the Restaurant!
5. **Customize Theme & Publish**:
   - Update primary/accent colors in **Website Builder**, preview in **Mobile / Tablet / Desktop** viewports, and publish to `/sites/webcraft-systems`.

