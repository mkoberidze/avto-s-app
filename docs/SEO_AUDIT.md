# SEO audit — sentra.ge (2026-12-23)

## Already in place before this audit
- Server-rendered head for every storefront URL (`Services/Seo/PageResolver`): title, description, canonical, robots, Open Graph/Twitter, JSON-LD, and a crawlable HTML snapshot that React replaces.
- Real 404s, 301s to canonical slug URLs, trailing-slash 301 in `.htaccess`, and private pages (cart, checkout, login, account, admin) served with `noindex`.
- Product JSON-LD with GEL price, availability and condition, with no ratings or reviews. "Price on request" products get no Offer.
- Split XML sitemaps cached for an hour, and a `robots.txt` that blocks the private paths.
- www → `https://sentra.ge` 301 (checked live).

## Issues found and fixed
- **Titles too long or mixed:** they used the "Georgian / English" topic label, e.g. `… | ვიდეოკამერები / Security cameras | SENTRA`. Products now use `{name} | {brand, if the name lacks it} | SENTRA`, capped at about 70 characters on a word boundary. Categories use `{name} — {topic} | SENTRA`. English terms people actually use (CCTV, NVR, smart lock) are worked into the Georgian copy. There are no `/en` pages, by decision.
- **Messy feed names** such as `კამერა,IP,Hikvision,DS-2CD2043G2-I,` are now cleaned for titles, H1s, breadcrumbs and cards, on both the server and the SPA.
- **Duplicate category descriptions:** every subcategory repeated its topic's intro. Now only the topic's own category shows the intro paragraph. Subcategory descriptions begin with their own name, product count and top brands.
- **Filter and sort URLs** (`?brand=`, `?sort=`, `?min_price=`, `?in_stock=` …) were indexable. Only `?q=` was excluded before. They are now `noindex, follow` with the clean canonical, on the server and in the SPA. Tracking parameters (utm, ref) are not affected.
- **No brand pages:** brand was only a filter. Added `/brands` and `/brands/{slug}` with an H1, a factual intro, product and category links, breadcrumbs + BreadcrumbList, and a `brands` sitemap section. They are linked from the product page, the home page, category pages and the footer. `NO_Name` gets no page (`config/seo.php` `ignored_brands`).
- **Product page content:** the snapshot now has one H1, `<h2>` description and spec sections, an HTML spec table built from the feed's `features`, and links to the brand and category pages.
- **JSON-LD:** Product now has `category` and `additionalProperty` (the feed's spec rows). It leaves out the brand when the brand is `NO_Name`. The business was a `Store` with an empty street address. It is now `Organization` until a real address is set in Settings, then `Store` with that address. WebSite points to it as publisher.
- **Glued words in descriptions:** `<p>a</p><p>b</p>` became `ab` in plain text. Block tags now end a word.
- **Images:** gallery thumbnails had `alt=""`. They now read "{name} — ფოტო N". Product cards have alt text. The main product photo (the LCP element) loads eagerly with `fetchpriority="high"` and is no longer lazy-loaded. Extra product photos are listed in the snapshot.

## Not changed, with reasons
- **`mpn` / `manufacturer`:** the feed has no model or manufacturer-company field. Its `მწარმოებელი` field holds the country, e.g. ჩინეთი. Nothing is guessed.
- **Pagination:** the catalog uses "load more", so there are no `?page=` URLs to handle. All products are reachable through the sitemap, the brand pages and the category links.
- **WebP/AVIF:** product photos are served by `shop.neotech.ge`. Converting them would need an image proxy and is out of scope.
- **Bundle:** the main JS bundle is 388 kB (122 kB gzip). The admin, account and checkout code is already split out, and nothing new was added.
- **hreflang:** the site is Georgian only, with `ka` + `x-default`, both pointing at the same URL. This is correct for one language.

## Actions for the site owner
- In Admin → Settings, fill in the **address, phone, e-mail and logo**. This turns the Organization markup into a Store/LocalBusiness and adds a logo to link previews.
- After deploying, resubmit `https://sentra.ge/sitemap.xml` in Google Search Console. The new `sitemaps/brands.xml` is listed in the index.
- This change needs no migrations and no composer changes.
