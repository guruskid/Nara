# SEO and metadata

NARA ships with technical SEO defaults for public pages.

## Metadata

Public pages use the shared `layouts.app`:

- unique page title and description via `@section('title')` / `@section('description')`
- canonical URL
- Open Graph tags and a 1200×630 image at `/images/og-nara.png`
- Twitter/X large-image cards
- Organization and WebSite JSON-LD, including a track-page SearchAction
- FAQPage JSON-LD on `/faq`
- optional Google/Bing site-verification tags

Set:

```dotenv
NARA_GOOGLE_SITE_VERIFICATION=
NARA_BING_SITE_VERIFICATION=
```

## Indexing rules

Indexed:

- `/`, `/how-it-works`, `/pricing`, `/faq`, `/contact`, `/security`
- `/ngn-collections`, `/usd-collections`
- `/developers`, `/track`
- `/terms`, `/privacy`, `/refund-policy`

No-indexed:

- `/admin/*`, `/developer/*`
- `/create/*`, `/orders/*`, `/pay/*`, `/sandbox/*`
- auth screens
- all error views
- search result variations of `/track`

`public/robots.txt` disallows the private areas and points to:

```text
https://getnara.com/sitemap.xml
```

Update the domain in `robots.txt` if deploying elsewhere.

## Sitemap

`GET /sitemap.xml` is generated from named public routes with `lastmod`, `changefreq` and priority. Add new public pages to `App\Http\Controllers\Public\SeoController` when they are created.

## Error pages

`resources/views/errors` includes branded views for:

400, 401, 402, 403, 404, 405, 408, 409, 410, 413, 414, 415, 419, 422, 429, 500, 501, 502, 503 and 504.

All are `noindex,nofollow` and give the user a safe next action. Payment-related errors explicitly warn against sending a second transfer without checking status.

## Before launch

- [ ] `APP_URL` and `NARA_DOMAIN` set to the live HTTPS domain.
- [ ] `robots.txt` sitemap URL matches the live domain.
- [ ] Submit `sitemap.xml` to Google Search Console and Bing Webmaster Tools.
- [ ] Verify the OG image loads over HTTPS.
- [ ] Confirm private pages return `noindex` and are disallowed in `robots.txt`.
- [ ] Add legal review pages where required.
- [ ] Confirm canonical URLs have no accidental query strings or localhost hostnames.
