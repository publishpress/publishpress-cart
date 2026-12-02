# Translation Delivery

Cart registers `publishpress-cart`, its GitHub repository and `PPCART_VERSION` with Hub. Hub downloads the site locale for that installed version, not the latest Cart release. Cart loads cached catalogs from `wp-content/uploads/publishpress/language-packs/` only when their `.release` marker matches `PPCART_VERSION`, preserving Loco overrides and existing WordPress fallbacks. Deactivating Hub leaves matching installed catalogs usable.

Cart deliberately excludes compiled catalogs from the plugin ZIP while keeping them in Git for the language-pack workflow. A fresh site without Hub or an existing WordPress language pack uses English. The library's Hub notice is opted in only on Cart screens; library 1.0.6 still requires a locally provided locale before showing it.

The stable release workflow calls the shared `language-pack.yml@v3` after the plugin build. It uploads committed PO and MO catalogs, with JSON when available, as `publishpress-cart-locales.zip` on the same release. The updated shared workflow then emits an edited-release event so Package Server can import the catalogs after the plugin ZIP has already been stored.

If publication fails, keep the release and tag. Run **Retry language packs** from `development` with that existing tag after this workflow is merged; do not recreate the release or repeat the WordPress.org deployment.

On the store's Pro product, set Free Version GitHub Repository to `publishpress/publishpress-cart`. The updated EDD/Simba registry uses that mapping to approve Free catalog imports without authorizing Free plugin ZIP distribution. The matching Package Server GitHub App needs access to the Free repository.

## Staging Checks

Use a disposable site with Hub's translation URL filter pointing to the staging Package Server. Check PHP and JavaScript strings in a non-English site language, repeated checks, a plugin version change, Loco overrides and Hub deactivation. Check the Hub notice on Cart screens with Hub inactive; other plugins' domains and screens must be unaffected.

Test standalone Free before Pro. Pro bundles its own Free copy and does not run beside an active standalone Free plugin. A Pro test build must include this updated Free implementation. A normal Free release also deploys to WordPress.org, so do not publish a Cart release solely to populate staging.
