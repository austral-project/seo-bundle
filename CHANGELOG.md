# Changelog

All notable changes to this bundle are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html). All Austral bundles share the same major and minor version.

## [Unreleased]

Complete rewrite of the bundle for Austral 4: every class of 3.1 is removed or replaced, without compatibility layer.
The bundle works alone on a single domain; several domains are given by the URL context provider of domain-bundle.
See [UPGRADE-4.0](UPGRADE-4.0.md).

### Added

- Translation `cache.types.austral_seo` (en, fr): the name of the entries of the bundle (URLs, sitemap) on the page of the caches of cache-bundle
- Scopes of the URL contexts in the admin (`Context\UrlContextScopeInterface`, tag `austral_seo.url_context_scope`, autoconfigured; `Bridge/Admin/AdminUrlContexts`): the module of the URLs, the redirections, the page "SEO optimization" and the columns of the URLs of the lists show the contexts of the languages of the content of the user (`ContentLanguages` of admin-bundle) that every scope allows (domain-bundle: his domains); a URL or a redirection of another context answers 404. `UrlParameterAdmin`, `RedirectionAdmin`, `SeoOptimizationForm` and `Listener\ListListener` get `AdminUrlContexts`
- Quick edit from the website (component `<twig:Austral:QuickEdit/>` of admin-bundle): `Bridge\Admin\QuickEdit\UrlQuickEditObjectProvider`
  gives the object of the URL displayed, and `FormListener::formQuickConfigure()` adds the SEO of this URL to its form
  (`UrlParameterFields::configureQuick()`): status, title, description, index, follow and protection.
- `Validator\UrlDestinationRules::isSamePath()`: whether the destination of a redirection is its own source.
- `symfony/polyfill-intl-messageformatter` is required: the ICU translations of the bundle failed (error 500 of the
  dashboard) without the `intl` extension of PHP.
- Dashboard, as in 3.1: the numbers of URLs are tiles of the admin (`DashboardEvent::addTile()`: published, drafts and unpublished), links to the module of the URLs for a user who can list it; the statuses index and follow of the current context and sitemap (`addStatus()`).
- Structured data (JSON-LD) set in the admin, without code (see the README, "Structured data (JSON-LD)"):
  - catalog of schema.org types (`JsonLd\Catalog\`: `JsonLdTypeInterface`, `AbstractJsonLdType`, `JsonLdProperty`,
    enums `PropertyType` and `JsonLdTypeGroup`, `JsonLdTypeRegistry`) and 35 types in `JsonLd\Type\`, in three groups:
    Google rich results, base types, read by Bing and the AI engines. A bundle adds a type with the tag
    `austral_seo.json_ld_type`;
  - configuration `austral_seo.json_ld.types` (`{ <key>: false }`): a disabled type leaves the admin, its rows are
    kept in the database and ignored;
  - entities `JsonLdMapping`, `JsonLdMappingTranslate` and `JsonLdMappingObject` (mapped superclasses, interfaces,
    repositories, `JsonLdMappingEntityManager` with the public alias `austral.entity_manager.json_ld_mapping`,
    skeletons): a row targets the whole site, a type of page (every page of the class, or only its pages chosen, all
    their languages and URLs) or a URL (one page, one language); its target is saved in the column `target`
    (`getTarget()`/`setTarget()`, enum `Enum\JsonLdMappingTarget`: `Site`, `ObjectClass`, `Url`); the whole site and a
    type of page are for every domain or one domain; the pages chosen, and the page of a URL, are `JsonLdMappingObject`
    entities (`getObjects()`, `addObject()`, `removeObject()`, `getObjectIds()`,
    `JsonLdMappingEntityManager::setObjectIds()`); `JsonLdMappingEntityManager` and `JsonLdMappingRepository` read
    the rows of a page (`selectForPage()`), the pages already chosen in another row (`sameObjectIds()`) and the keys of
    the target of a row (`targetKeys()`); its free texts are translated with entity-translate-bundle;
  - attribute `#[JsonLd]` on an entity: the structured data by default of its pages, written by the developer;
  - `JsonLd\Mapping\MappingResolver`: at most one node by type, in the order attribute, whole site, every page of the
    type, pages chosen, URL (domain, else every domain, at each level); the most precise row wins. The rows of the
    whole site also apply to the pages without object, and a page reads its rows in one query
    (`JsonLdMappingEntityManager::selectForPage()`). A value that comes from a row of the whole site is read without
    object (`MappingRow::$target` and `$siteValues`);
  - `JsonLd\Provider\MappedJsonLdProvider` (priority -100) and `JsonLdNodeBuilder`; a `WebSite` refers to the
    `Organization` of the page as its `publisher` (`@id`);
  - variables `%page.…%`, `%object.…%`, `%site.…%` and `%item.…%` (`JsonLd\Variable\`: `VariableCatalog`,
    `ObjectVariableDiscoverer`, `TemplateParser`, `VariableResolver`), on a closed list, read with PropertyAccess,
    without Twig nor expression; `%%` for a `%`. Personal data, secret fields and user accounts are left out by
    default;
  - event `Event\JsonLdVariablesEvent` (`austral.seo.json_ld_variables`): adds or removes the variables of a class;
  - variables of the site: `JsonLd\Variable\SiteVariableProviderInterface` (tag `austral_seo.site_variable_provider`
    with a priority), `SiteVariables` (read once by request and context) and `SeoSiteVariableProvider` (priority
    -100: `site.name` from the title suffix, `site.url`). With domain-bundle and website-bundle, `site.name` comes
    from the name of the domain (priority 10), then from website-bundle (0), then from the title suffix;
  - lists of objects (`ItemList`): `JsonLd\Mapping\JsonLdItemList` (public alias `austral.seo.json_ld_item_list`),
    `ItemListResolverInterface` (tag `austral_seo.json_ld_item_list_resolver`), `ItemListLoader` and `ListSource`
    (class, filter by relation, order, maximum); only the published and public objects are kept, 100 at most;
  - constraint `Validator\KnownVariables` ("Unknown variable: %object.titre%"); a row of the whole site has the
    variables of the page and of the site only (a `%object.…%` is refused);
  - admin module `seo/json-ld` ("Structured data", `Bridge\Admin\JsonLdMappingAdmin`): a row is created in two steps
    (target, type of page, page of a URL, domain and type; then the rest), and its target, type of page, page and type
    are then fixed (read only, a value sent is ignored); pages chosen in a multiple select; domain, source of each
    property, source of the list, preview on a real page, number of pages concerned (pages, not URLs) and of pages
    with a required property without value, link to the test of the rich results of Google; a duplicate (same type,
    domain and target, or a page already chosen in another row) is refused, also when the other row is disabled;
    "Duplicate" (copy disabled, not proposed and refused for a row of the whole site or of every page of a type on a
    single domain); a filter by page, the rows that apply to it (`Filter\JsonLdObjectFilter`); the defaults
    `#[JsonLd]` in the same list, shown "replaced by" a row of the whole site or of every page of the type that
    replaces them, with "Customize" (child module `seo/json-ld/customize`, `JsonLdCustomizeAdmin`, POST and CSRF
    token); roles `ROLE_SEO_JSON_LD...`;
  - in the form of an object with a URL, the fieldset "Structured data" (`JsonLdObjectLink`): the number of types
    enabled for this page and a link to the module filtered on it, whose "Add" chooses its type of page and this page
    (`FormListener` gets the optional argument `$jsonLdObjectLink`).
- The status of a URL changed from the list of the objects (e.g. the pages) goes back to this list, and no longer to the list of the URLs (`_back` of admin-bundle)
- URL contexts: `Context\UrlContext` (a domain, `null` on a single domain, and a language; key `default_<language>` or
  `domain-<id>_<language>`), `Context\UrlContextProviderInterface` (current context, contexts of the site and of an
  object, allowed parent, host, scheme, SEO settings `UrlContextSettings`, label) and its default implementation
  `Context\SingleSiteUrlContextProvider` (one context by language of `austral_seo.languages`, settings of
  `austral_seo.defaults`, host of the request). domain-bundle overrides the alias of the interface for several domains;
  `austral_seo.languages` and `austral_seo.defaults` stay its fallback.
- One `UrlParameter` by object, by domain and by language. An object of every domain has one URL by site, each with
  its own SEO, status and settings.
- Each URL (domain + language) has its own last segment (`pathLast`): the same in every context at creation, then
  changed on its own; the path is the path of the parent in the same context plus the segment; the cascade to the
  URLs under it and the automatic redirection stay in this context.
- Unique paths in a context: a suffix (`-2`, `-3`...) is added to a path already taken (`Generator\PathAllocator`), and
  unique indexes guarantee it in the database.
- Generation of the URLs only when the objects are written (`Generator\UrlParameterGenerator`, `Listener\DoctrineListener`
  on `onFlush`/`postFlush`, `Listener\EntityManagerListener` for the copies); command `austral:seo:generate
  [--context=<key>]`, by batches.
- Automatic redirections (`Generator\RedirectionGenerator`): `old → new`, `X → old` becomes `X → new` (no chain), an
  active redirection whose source is the new path is disabled, never `A → A`; the automatic redirections of a deleted
  URL are disabled. Redirections always belong to a context; status codes 301 (default), 302 and 410.
- Change of domain of an object: `Listener\DoctrineListener` tells `UrlParameterGenerator::generate(object,
  ?UrlContext $only = null, bool $domainChanged = false)` when the changeset of the object (of its master for a
  translation) has `domainId` or `domainIds` (`DoctrineListener::DOMAIN_FIELDS`). The URLs of the contexts that the
  object no longer has are then deleted: no redirection between the sites, the automatic redirections to them
  disabled, their path released; a URL prepared for such a context is not saved. Never on a save without change of
  domain, nor by `austral:seo:generate`, nor for one context; an object without any context (a disabled site, an
  unknown domain) keeps all its URLs.
- Compact index of the URLs by context (`Index\UrlIndex`, `Index\IndexedUrl`): loaded at its first use in a request,
  kept in the pool `austral_cache.render` of cache-bundle when the cache is enabled, invalidated when a URL or a
  password list is saved, reset between two requests (`kernel.reset`).
- `Routing\UrlResolver` (path of a context → URL or active redirection; request attribute
  `UrlResolver::REQUEST_ATTRIBUTE`), `Routing\UrlGenerator` and `Routing\LinkResolver` (implementation of
  `LinkResolverInterface` of contracts). Public aliases `austral.seo.url_resolver`, `austral.seo.url_generator`.
- `Seo\SeoMetadata` (public alias `austral.seo.metadata`) and the Twig component `<twig:Austral:SeoHead />`: title and
  suffix of the context, description, absolute canonical, robots, Open Graph, Twitter.
- `hreflang`: the alternates of a page in the other languages of its domain and `x-default`, in `SeoHead` and in the
  sitemap (`xhtml:link`).
- Sitemap (`/sitemap.xml`, `/sitemap-{context}-{page}.xml`: published, indexed and public URLs, `lastmod`, sitemap
  index for several contexts or more than 50 000 URLs, cached by host) and `/robots.txt` (`Disallow: /` outside of
  `prod`, rules of `austral_seo.robots.rules`, profiles of the robots of the AI `open`, `cited`, `closed`, line
  `Sitemap`) are served by seo-bundle.
- Protection of the URLs: access `public` or `protected` (`Enum\UrlAccess`), entities `PasswordList` and `Password`
  (hashed passwords, active status, expiration), role `austral_seo.protection.role` (default
  `ROLE_SEO_PROTECTED_ACCESS`, `ROLE_ROOT` always), inheritance by the URLs under a protected URL,
  `Protection\ProtectionChecker` (session by list with a signed fingerprint of the password, checked on each request),
  `Listener\ProtectionListener` (`kernel.controller`), route `austral_seo_protection_unlock` (POST, CSRF, rate limiters
  `austral_seo_unlock` by IP and `austral_seo_unlock_url` by URL), overridable template
  `@AustralSeo/protection/unlock.html.twig`. A protected URL is `noindex`, out of the sitemap and of Elasticsearch,
  and private for the HTTP caches.
- Bridge with entity-file-bundle: voter `Bridge\EntityFile\FileAccessVoter` on `AUSTRAL_FILE_ACCESS` for the private
  files, in two steps:
  - a private field of the entity itself: granted only when its URL is published, protected and opened by the visitor
    (role, password of an unlocked list); a public URL never opens it;
  - otherwise, the owners given by the event `FileOwnerEvent` of entity-file-bundle (the entity itself excluded):
    granted when the URL of an owner is published and public, or published, protected and opened by the visitor, or
    when an owner without URL is given as public (`addOwner($owner, true)`: library, navigation of content-block-bundle);
    a public owner with a URL follows the rules of its URL;
  - a translation is judged with the URL of its master in the language of the translation, on the domain of the
    current context, only when this context is served; never with the URL of another language;
  - a file used by several owners is open as soon as one of them opens it;
  - otherwise the voter abstains (it never denies): the voter by role of entity-file-bundle decides.
  The constructor takes `UrlIndex`, `ProtectionChecker`, the event dispatcher, `UrlObjectRegistry` and
  `UrlContextProviderInterface`.
- Bridge with admin-bundle 4 (`src/Bridge/Admin/`, loaded only when admin-bundle is enabled):
  - modules `seo/url` (tree of the URLs by context, flat list when filtered), `seo/redirection` and
    `seo/password-list`;
  - SEO fieldset by URL in the forms of the objects with a URL (preview of the result of Google, counter of
    characters, search engines, social networks, protection), with a form error for a parent that is not allowed;
  - role `ROLE_SEO_PROTECTION` (or `ROLE_ROOT`) to change the protection of a URL; read only otherwise;
  - the module `seo` declares `ROLE_SEO_PROTECTION` and the role of `austral_seo.protection.role`: created by
    `austral:admin:roles`, given in the form of the groups (translations `roles.protection`, `roles.protected-access`);
  - in the lists of the objects with a URL: a column of the status of the URL by context, changed from the list with
    the toggle right of the module of the URLs (read only otherwise; "URL status" with a single context), a column
    "URL access" (padlock and context of each protected URL), always shown, and a filter on the status;
  - the statuses of a URL in the columns of the status (`UrlParameterFields::statusChoices()`, the module of the URLs
    and the lists of the objects) have a color (`status` of a choice of `ChoicesColumn`: published `success`, draft
    `warning`, unpublished `neutral`) and unpublishing asks for a confirmation (`confirm`); requires list-bundle with
    these keys;
  - dashboard tiles of the published and other URLs.
- Admin: page module `seo/seo` "SEO optimization" (`Bridge\Admin\SeoOptimizationAdmin`, form built by
  `Bridge\Admin\SeoOptimizationForm`, key `optimization`, `GET|POST /austral-admin/seo/seo`), as in 3.1: the titles,
  the descriptions and the last segments of the paths of the URLs in one form with three tabs ("Titles & descriptions",
  "Urls", "Google results", preview refreshed while typing); one context, one class of object (in the order of the
  navigation of the admin) and one page of 100 URLs at a time (`?context=`, `?group=`, `?page=`); padlock of the
  protected URLs and link to the form of the object; `security_key: seo/url` (`ROLE_SEO_URL` opens the page, the right
  to edit in the module of the URLs saves it; read only without it, a POST answers 403; 422 for a form with errors);
  only the URLs sent and changed are saved, in one flush, by the generator (unique path, cascade, 301 redirections);
  a form cut by `max_input_vars` is refused with a message, nothing saved. Needs the version of admin-bundle with
  `PageAdminEvent::setStatus()` and the variable `save` of `@AustralAdmin/module/form.html.twig`.
- Admin: the Google preview shows the breadcrumb of Google before the last part of the path
  (`www.site.fr › en › services › contact`: host of the context of the URL, then the parts of its absolute URL), Twig
  function `austral_seo_google_breadcrumb()` (`Bridge\Admin\Twig\GooglePreviewExtension`); the path alone when the
  URL has no route.
- Admin: `Bridge\Admin\UrlModuleLocator` (service): `find()` gives the module of the URLs, whatever its path (the first
  module of the entity of the URLs whose Admin is `UrlParameterAdmin`), `null` when it is disabled.
- Admin: public methods of `UrlParameterFields`: `pathLastField(array $options = [])`, `seoTitleField()`,
  `seoDescriptionField()` and `counter(int $max)` (private before), used by `configure()` and the page
  "SEO optimization".
- `UrlParameterRepository::countByObjectClass(UrlContext)` (number of URLs of a context by class),
  `selectByObjectClass(UrlContext, string $objectClass, int $offset, int $limit)` (a page of the URLs of a class, by
  path) and `selectByIds(UrlContext, string $objectClass, array $ids)` (URLs of a class in a context among ids, by
  path; `[]` without query).
- Bridge with elastic-search-bundle 4 (`src/Bridge/ElasticSearch/`): a document by URL, only for the published and
  public URLs, in the language of the URL, updated when a URL alone changes (status, access, password lists, path,
  deletion). The values of the object were read in the current language, and `language` was not filled.
- `Event\TreePageParentEvent` (`austral.seo.tree_page_parent`): dispatched by the generator of the URLs when a
  `TreePageInterface` has no parent in memory for the domain of a context; a listener gives the parent with
  `setParent()` (website-bundle: the page listing the class in this domain). The parent given is checked by
  `isAllowedParent()` as any other, then kept on the object when it uses `TreePageParentTrait` (not asked again).
  Without listener, nothing changes and no query is made.
- `UrlResolver::resolveObject(UrlParameterInterface|IndexedUrl $url)`: the object of a URL in one query, a translated
  object with its translations (relation `translates`) and the language of the URL as current language; no query
  for an object already held by Doctrine; `null` for a class without URL or a missing object.
- `UrlParameter` implements `CropperInterface` (column `cropper_data`) for its social image.
- Configuration: `languages`, `defaults` (`index`, `follow`, `title_suffix`, `title_suffix_homepage`), `routes.page`
  (default `austral_website_page`), `routes.homepage` (default `austral_website_homepage`), `protection.role`,
  `protection.session_ttl`, `robots.rules`, `robots.ai_profile`.
- Translations of the validator messages (domain `validators`, English and French).
- Social profiles of the site: `Seo\SocialProfiles` (constructor `(SiteVariables $siteVariables)`), read from the
  variables of the site `site.sameAs` and `site.name` (valid `http(s)` URLs without duplicates, `@account` of the X
  profile, name of the organization). `SeoMetadata` writes `twitter:site`.
- JSON-LD extension point (`JsonLd\`): `JsonLdProviderInterface` (tag `austral_seo.json_ld_provider` with priority,
  autoconfigured), `JsonLdContext` (URL context, URL, homepage, canonical URL, URL of the homepage, object of the page
  loaded on first use), `JsonLdCollector` (one `@graph` by page, the node of the highest priority kept for a same
  `@id`, the nodes of a provider that throws ignored and logged, encoding safe in a `<script>`; no JSON-LD on a
  protected page, by its URL or a parent: no provider is called).
  `SeoMetadata::getJsonLdContext()` and `getJsonLd()`; `<twig:Austral:SeoHead />` renders the script with the CSP
  nonce.
- Monolog channel `austral_seo` (errors of the JSON-LD).
- Tests of the bundle.

### Changed

- Navigation of the admin: the position of the module SEO is 200 (520 before), the first of the settings of the site
- **BREAKING** In the page of the list of a translated entity with two languages of the content or more (column "Languages" of admin-bundle, `ListAdminEvent::getLanguagesColumn()`), `Bridge\Admin\Listener\ListListener` no longer adds the columns `urlStatus_<context>`: the status of the URL in each language is given to the column of the languages (`LanguagesColumn::setStatus()`), its label in its colors next to the code of the language, its arrow changing it with the same toggle and the same right; the column of the languages takes their place, before "URL access". The URL of a language: its context of this language in the site of the current context, else its first site. The export, the entities not translated and a single language keep the columns by context. Requires admin-bundle with `LanguagesColumn`. See [UPGRADE-4.0](UPGRADE-4.0.md)
- **BREAKING** `Controller\ProtectionController::__construct()` takes `UrlContextProviderInterface` after `UrlGenerator`.
- **BREAKING** `Routing\UrlResolver::resolve()` returns `null` for an active redirection to its own path (it never ended).
- **BREAKING** The form of a redirection refuses an empty destination (but for a 410) and a destination that is the
  source (`austral_seo.redirection.destination_required` and `same_path`, domain `validators`); the homepage is shown `/`.
- **BREAKING** The sitemap of a context whose indexing is disabled is empty, and is not in the sitemap index any more; its
  URLs are not alternates of the other languages in the sitemaps. `Sitemap\SitemapBuilder::getIndexedContexts()`.
- Admin: the fieldset `devConfig` added by `Bridge\Admin\Listener\FormListener` to the form of an object with URLs is added by `FormMapper::addDevFieldset()` of form-bundle: always at the top of the form. Requires form-bundle with `FormMapper::addDevFieldset()`
- **BREAKING** The SEO title, description and canonical and the social title and description of a URL are plain texts (rule `text` of entity-bundle): `L'été & co` is saved as typed, and no longer as `L&#039;été &amp; co`. Convert the values already saved, see [UPGRADE-4.0](UPGRADE-4.0.md)
- **BREAKING** New entities of the application `JsonLdMapping`, `JsonLdMappingTranslate` and `JsonLdMappingObject`
  (tables `austral_seo_json_ld_mapping`, `austral_seo_json_ld_mapping_translate` and
  `austral_seo_json_ld_mapping_object`), parameters `austral.entity.json_ld_mapping.class`,
  `austral.entity.json_ld_mapping_translate.class` and `austral.entity.json_ld_mapping_object.class`, and their
  `resolve_target_entities`: without these entities, Doctrine does not start.
- Page "SEO optimization" (`/seo/seo`): without `?context=`, the first context in the order of the provider (the position of the domains) is shown, no longer the context of the host of the admin; the choice of the context is in the column on the right of the form (fieldset `seoOptimizationContexts` in position `right`, template `seo-optimization-contexts`, translation `fieldset.seoOptimizationContexts`), the choice of the class stays above the URLs (the template `seo-optimization-selector` has the variable `groups` only)
- Admin: `isActive` of a redirection and the status of a URL (`UrlParameterFields::statusField()`, which returns a `SwitcherField`) are `SwitcherField`s of form-bundle instead of `ChoiceField`s with `direction` `vertical` (removed from form-bundle): same choices, colors and rendering
- **BREAKING** Requires PHP 8.4, Symfony 7.4, Doctrine ORM 3, and the Austral bundles cache, contracts, entity,
  entity-file, entity-translate (register `AustralEntityTranslateBundle`), http and tools 4.x, `symfony/property-access`
  and `symfony/event-dispatcher`. seo-bundle no longer depends on http-bundle for the domains, nor on website-bundle.
- **BREAKING** Every PHP file is in strict mode (`declare(strict_types=1)`).
- **BREAKING** Services are defined explicitly (no autowiring, no autoconfiguration). The service ids are the class
  names and are private; the public aliases are `austral.seo.config`, `austral.seo.url_resolver`,
  `austral.seo.url_generator`, `austral.seo.metadata`, `austral.entity_manager.url_parameter`,
  `austral.entity_manager.redirection` and `austral.entity_manager.password_list`.
- **BREAKING** Modern structure of the bundle: `src/`, `config/`, `templates/`, `translations/`. Template namespace
  `@AustralSeo`.
- **BREAKING** The container parameter `austral_entity_seo` is renamed `austral_seo`; the XML namespace of the
  configuration is `https://austral.dev/schema/dic/austral_seo`.
- **BREAKING** `#[UrlParameterObject]`: arguments `(methodGenerateLastPath, methodUrlName, keyForObjectLink, route)`;
  `methodUrlName` is now the second argument (third in 3.1).
- **BREAKING** `austral_path()` and `austral_url()` take the target (entity, `UrlParameter` or `IndexedUrl`), the
  parameters and an optional `UrlContext`; the route is no longer an argument (route of the entity or
  `austral_seo.routes.page`), and `"current"` or a domain id is no longer accepted.
- **BREAKING** `UrlParameterTrait`: `getUrlParameter(?UrlContext)` returns an `IndexedUrl` read from the index
  (`null` when the object has no URL); `addUrlParameter()`, `getUrlParameters()` and `setUrlParameters()` are removed.
  The entity implements `UrlParameterAwareInterface`.
- **BREAKING** `TreePageInterface` only requires `getTreePageParent(?string $domainId = null)`; `TreePageParentTrait`
  keeps a parent by domain (`addTreePageParent($parent, ?string $domainId = null)`).
- **BREAKING** `UrlParameter`: `objectRelation` is split into `objectClass` and `objectId`; `status` is the enum
  `PublicationStatus` of contracts; new fields `domainId`, `access`, `passwordLists`; `language` is required. See the
  database section of UPGRADE-4.0.
- **BREAKING** `Redirection`: the relation `relationEntityName`/`relationEntityId` is replaced by `urlParameter`
  (foreign key, `SET NULL` when the URL is deleted); `isActive`, `isAutoGenerate`, `statusCode` (default 301) and
  `language` are required.
- **BREAKING** Destinations of the redirections (`Validator\UrlDestinationRules`, `Validator\AllowedDomain`): an
  internal path, with an optional query and fragment (`/search?q=shoes`), or an absolute `http`/`https` URL of
  `austral_seo.redirection.allowed_domains`; `\`, spaces, control characters, `//` at the start, `@` in the authority
  and other schemes are refused. An internal destination is stored without its `/` around the path.
- **BREAKING** The command `austral:seo:url-parameter` is replaced by `austral:seo:generate`.
- **BREAKING** The admin bridge is written for admin-bundle 4: the modules are added by `prepend()`
  (`AdminModulesPrepender`); the module of the URLs is `seo/url` (`seo/seo` in 3.1); the parameters
  `austral.admin.class.*` and `austral.admin.modules.entity_seo_bundle.*` are not kept.
- **BREAKING** The protection of the pages is managed by seo-bundle, for any entity with a URL; it replaces the
  columns `security`, `security_password` and `security_role` of `UrlParameter`.
- **BREAKING** Admin: the constructor of `Bridge\Admin\Listener\ListListener` takes `UrlModuleLocator $urlModuleLocator`
  instead of `$moduleFactory`, `$moduleRegistry` and `$urlParameterClass`; only an application that builds this
  listener itself is concerned.
- `austral_seo.nb_characters.ref_title` and `ref_description` are integers (at least 1).
- The bridges are loaded from the registered bundles, not from `config/bundles.php` of the application.

### Fixed

- SEO optimization: the fields of a URL are in a group with the name of the page (RGAA 11.5); the texts of a URL in another language than the page have the attribute `lang` (RGAA 8.7); the panels of the tabs are `div`, no longer the items of a list (RGAA 9.3).
- List of the structured data: a row is named by its type, its target and its domain for the screen readers, the type alone was the same on several rows
- JSON-LD: two paragraphs, two items of a list or two lines (`<br>`) of a rich text are separated by a space. They were
  written as a single word: `First.Second`.
- Module "Structured data": the sub-properties of a list whose source is a collection (the questions of a `FAQPage`...) are one
  under the other. They were side by side, and their fields overlapped.
- Darkmode: the texts of the Google preview take the colors of the dark theme of Google. They kept those of the light theme,
  unreadable on the dark background.
- Protection: on a site in several languages, the right password answered 404 out of the first language, as the route
  `austral_seo_protection_unlock` has no language. The URL is searched in every context of the host of the request, never
  in another host.
- `hreflang` of a language with a territory: `fr-FR`, no longer `fr_FR` (`Austral:SeoHead` and sitemap).
- `Generator\UrlParameterGenerator::prepare()` called again on an object created in the same request, after its flush,
  gives its saved URLs: it made new ones, refused by the unique index.
- French translations: "Aller sur la page", "Statut global", "Générée automatiquement ?" and the help of the sitemap.
- No URL is created or loaded when an entity is read (`postLoad`): the URLs of all the domains and languages are no
  longer loaded on each request.
- The services keep nothing from one request to the next (`kernel.reset`).
- Every flush is handled, not only the first one.
- A copy gets `<segment>-copy` once, instead of `-copy--copy-`.
- The chains of redirections are updated (`X → old` becomes `X → new`).
- An old path is no longer resolved as a page after its URL changed.
- The URLs of an object are searched by domain (the language was given instead of the domain).
- No query on fields that do not exist (`retreiveByEntity()`).
- No DQL built with the language in the string (injection): every value is a parameter.
- The counters of the statuses of the dashboard.
- The shared router is no longer changed to generate a URL of another domain.
- The messages of `AllowedDomain` are translated (they were in French, written in the code).
- Open redirection: a destination with `\`, a control character or `@` in its authority, or without `http(s)://`, is
  no longer accepted (only `parse_url()` was used, and only on `http(s)://` values).
- A page and its sub-page whose last segments change in the same flush: the path of the sub-page keeps its new
  segment (`DoctrineListener` makes the deepest URLs again first; the sub-page was moved by its parent with its old
  segment), and no redirection is created from a path that the sub-page only had in memory during the flush
  (`RedirectionGenerator`): `services/contact` gives `expertises/write-us` with the redirections `services` →
  `expertises` and `services/contact` → `expertises/write-us`, and none from `services/write-us`.

### Removed

- The template `admin/dashboard/dashboard.html.twig` (block `urls` of the dashboard): the URLs are tiles of the admin.
- **BREAKING** `Annotation/` (`@UrlParameterObject`, `@UrlParameterAction`).
- **BREAKING** The attribute `#[UrlParameterAction]`.
- **BREAKING** `Entity\Traits\EntitySeoTrait` and `Entity\Traits\EntityRobotTrait`, with their columns on the entities
  of the application (`ref_title`, `ref_description`, `ref_url`, `ref_url_last`, `canonical`, `homepage_id`,
  `status`, `is_index`, `is_follow`, `in_sitemap`).
- **BREAKING** `Services\UrlParameterManagement`, `Services\RedirectionManagement`, `Services\UrlParameterMigrate` and
  the migration of the 3.0 values; the migration of the 3.1 data will be given by upgrade-bundle.
- **BREAKING** `Model\UrlParametersByDomain`, `Routing\AustralRouting`, `TwigExtension\RoutingExtension` (replaced by
  `Twig\SeoExtension`).
- **BREAKING** The admin screen of the URL conflicts (`Admin\UrlConflictAdmin`, module `seo/url-conflict`): the paths
  are unique. `Admin\SeoAdmin` and `Admin\RedirectionAdmin` are replaced by the classes of `Bridge\Admin`.
- **BREAKING** `Column\UrlParameterStatus`, `Form\Field\PathField`, `Form\Type\UrlParameterFormType`.
- **BREAKING** `Event\UrlParameterEvent` and `EventSubscriber\UrlParameterSubscriber` (events
  `austral.seo.url_parameter.start` and `austral.seo.url_parameter.finish`).
- **BREAKING** `ORM\QueryConditionUrlParameter*`, `Listener\UrlParameterQueryBuilderListener`,
  `Listener\ConfigurationCheckerListener`, `Listener\ModuleListener`, `Listener\FormListener`,
  `Listener\DashboardListener` and `Listener\ElasticSearchListener` of 3.1 (the admin and Elasticsearch listeners are in
  `Bridge\Admin` and `Bridge\ElasticSearch`).
- **BREAKING** Fields of `UrlParameter`: `inCacheEnabled`, `isVirtual`, `objectKeyname`, `objectRelation`,
  `actionRelation`, `actionParameters`, `keyLink`, `security`, `securityPassword`, `securityRole`.
- **BREAKING** Fields of `Redirection`: `relationEntityName`, `relationEntityId`.
- **BREAKING** The service ids of 3.1 (`austral.seo.routing`, `austral.seo.url_parameter.management`,
  `austral.seo.redirection.management`, `austral.seo.url_parameter.migrate`, `twig.extension.seo`...).
- **BREAKING** The container parameter `austral_entity_seo`.

## [3.1.0] - 2022-09-17

- Is new bundle for the old bundle austral-project/entity-seo-bundle
- Updated bundles version to 3.1 for use the new Entities Interfaces
- Added UrlParameter entity
- Adding UrlParameterManagement service
- Created UrlParameter if Object is UrlParameterObject Annotation
- Created Redirection if UrlParameter Path changed
- Multi Domain
- Adding the deprecated class for migrate

## 2.x and 1.x

These versions were not open source and have no public documentation.

[Unreleased]: https://github.com/austral-project/seo-bundle/compare/v3.1.2...4.x
[3.1.0]: https://github.com/austral-project/seo-bundle/releases/tag/v3.1.0
