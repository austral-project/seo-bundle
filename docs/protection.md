# Protection of the URLs

Any entity with a URL (`#[UrlParameterObject]`) can be protected: the protection is a setting of its URL
(`UrlParameter`), in each context (domain + language). In 3.1, it was a setting of the pages of website-bundle.

## Who opens a protected URL

A URL has an access: `public` (default) or `protected` (`Austral\SeoBundle\Enum\UrlAccess`).

| URL | Opened by |
|-----|-----------|
| public | everybody |
| protected, without password list | the users with the role `austral_seo.protection.role` (`ROLE_SEO_PROTECTED_ACCESS` by default) or `ROLE_ROOT` only |
| protected, with password lists | the users with the role, and the visitors who gave a valid password of one of the lists of the URL |

The roles are checked with `isGranted()` of the authorization checker of Symfony: security-bundle is not needed. With
admin-bundle, the module `seo` declares the role of the configuration and `ROLE_SEO_PROTECTION` (see below): the command
`austral:admin:roles` creates them, and the form of the groups gives them. A value that is not a role to give
(`IS_AUTHENTICATED_FULLY`, `ROLE_ADMIN_ACCESS`...) is not declared. After a change of `protection.role`, run the command
again; the former role stays in the database.

The URLs under a protected URL (path `<parent>/...`) are protected too, by the password lists of their nearest
protected parent. The effective access is computed in the index of the URLs, which is dropped when a URL or a password
list is saved.

A protected URL is:

- `noindex` in `<twig:Austral:SeoHead />`, even when the URL or the context are indexed;
- out of the sitemap;
- out of Elasticsearch (bridge of elastic-search-bundle);
- sent with `Cache-Control: private`.

## Password lists

A password list (`PasswordList`, table `austral_seo_password_list`) has a name and passwords (`Password`, table
`austral_seo_password`): a label, the hash of the password (`password_hash()`, the password itself is never saved), a
status (active or not) and an optional expiration date. A password is valid when it is active and not expired. The
lists are shared: a list can be attached to several URLs (table `austral_seo_url_parameter_password_list`).

The lists are managed in the admin module `seo/password-list`. In the form of a password, the field of the password is
empty: a value replaces the password.

In the SEO form of a URL (module `seo/url`, or the SEO fieldset of the form of its object), the access and the password
lists are changed only by the users with the role `ROLE_SEO_PROTECTION` or `ROLE_ROOT`. The other editors see the
protection read only. The module `seo/password-list` keeps the roles of its module (`ROLE_SEO_PASSWORD_LIST`...).

## The check of a request

`Austral\SeoBundle\Listener\ProtectionListener` listens to `kernel.controller` and `kernel.response`, for the main
request only. It reads the URL of the request in the attribute `UrlResolver::REQUEST_ATTRIBUTE`
(`_austral_seo_url_parameter`), which the site must set before `kernel.controller`:

```php
use Austral\SeoBundle\Entity\Interfaces\UrlParameterInterface;
use Austral\SeoBundle\Routing\UrlResolver;

$resolved = $urlResolver->resolve($slug);
// resolve() also returns the drafts, and the redirections
if ($resolved instanceof UrlParameterInterface && $resolved->isPublished())
{
  $urlResolver->setRequestUrlParameter($request, $resolved);
}
```

When the URL is protected:

1. the visitor opens it (role, or valid password in the session): the controller runs, the response is private;
2. the URL has no password list: `AccessDeniedException` (the firewall of the application sends to its login page, or
   a 403 is returned);
3. otherwise the controller is replaced by the password form, with the status 403 and a private response.

The check is made again on each request: a password that is disabled, expired, deleted or changed closes the URLs at
the next request.

## The password form

The form is the template `@AustralSeo/protection/unlock.html.twig`. Override it in
`templates/bundles/AustralSeoBundle/protection/unlock.html.twig` to give it the layout of the site, and keep its
fields. Variables:

| Variable | Content |
|----------|---------|
| `url_parameter` | the `IndexedUrl` of the protected URL (`url_parameter.id`, `url_parameter.language`) |
| `action` | the URL of the route `austral_seo_protection_unlock` |
| `csrf_token` | the CSRF token (id `austral_seo_unlock`) |
| `errors` | translation keys of the domain `austral` (`protection.errors.password`, `protection.errors.tooManyAttempts`) |

The fields sent are `_token`, `url_parameter` (id of the URL) and `password`. The name of the protected page is not
shown.

The route `austral_seo_protection_unlock` (`POST /austral-seo/unlock`, `ProtectionController::unlock()`):

1. checks the CSRF token: 400 when it is invalid or when there is no CSRF token manager
   (`framework.csrf_protection`);
2. consumes a token of the rate limiter by IP `austral_seo_unlock` (5 attempts a minute by default);
3. finds the URL in the contexts of the host of the request, in every language: the same 404 when it does not exist, is
   a URL of another host, is not published, or needs no password;
4. reads the rate limiter by URL `austral_seo_unlock_url` (20 refused attempts a minute by default);
5. checks the password against the valid passwords of the lists of the URL; a refused password consumes a token of
   the rate limiter by URL.

The route has no language, and does not need one: the visitor goes back to the page in its language. An application that
already gives it one (a route of the same name, `/{_locale}/austral-seo/unlock`) can keep it.

It always redirects (303) to the URL of the page, computed again (never a URL sent by the client); an error is given to
the form by a flash message.

The rate limiter by URL counts the refused passwords only, so that valid passwords never lock a page. Its limit is
read without a token, then a token is taken on a refusal: parallel requests may pass a few more attempts than the
limit on a URL. This overrun is bounded by the rate limiter by IP, consumed on every attempt. Behind a proxy, set
`framework.trusted_proxies`, or all the visitors share the IP of the proxy.

## The session

The session keeps, by password list, the password given: its id, a fingerprint of its hash signed with
`kernel.secret` (HMAC SHA-256) and the time it was given. It never keeps a global "unlocked" state:

- a password opens all the URLs protected by the same list, and only them;
- the session is migrated when a password is accepted;
- a password whose value changed in the admin no longer opens anything (the fingerprint differs);
- with `austral_seo.protection.session_ttl` (seconds), a password given is valid this time only; `0` keeps it for the
  life of the session.

## Files

The private files of entity-file-bundle (`visibility: private`) are sent after a vote on `AUSTRAL_FILE_ACCESS`. The
voter `Austral\SeoBundle\Bridge\EntityFile\FileAccessVoter` decides from the URL of the object that shows the file. It
never denies: when it does not grant the access, it abstains, and the voter by role of entity-file-bundle
(`austral_entity_file.private.access_role`) and the voters of the application decide.

### 1. A private field of the entity itself

The entity of the `PrivateFile` (a private field of a page, for example) opens the file only when its URL is
published, protected, and opened by the visitor (role, or password of an unlocked list, as for the page).

A public URL never opens a private field of the entity itself: on a public page, such a file stays reserved to the
role. A URL in draft, unpublished or missing gives nothing at this step.

### 2. The owners of the file

Otherwise, the voter dispatches `Austral\EntityFileBundle\Event\FileOwnerEvent` (`austral.entity_file.file_owner`). The
bundles that know which objects show the file answer with `addOwner($owner, bool $public = false)`. content-block-bundle
answers for the files of the blocks with the object that carries the block, and with its master for a translation. If
a listener gives the entity of the file itself, it is ignored.

| Owner | Access |
|-------|--------|
| URL published and public | everybody |
| URL published and protected | the rules of the page: the role, or a password of an unlocked list of the URL |
| URL in draft or unpublished, or no URL in the context | nothing: the next owner is checked |
| no URL (no `#[UrlParameterObject]`), given as public (`addOwner($owner, true)`) | everybody, as a public file |
| no URL, not given as public | nothing: the next owner is checked |

An owner given as public that has a URL follows the rules of its URL: the marker never opens a protection.
content-block-bundle gives the libraries and the navigations as public: they have no URL and are shown on several
pages.

### Translations

The routes of the files have no language. A translation (`TranslateChildInterface`), the entity of the file or an
owner, is judged with the URL of its master in the language of the translation, on the domain of the current context.
It never takes the URL of another language: a page public in `fr` and protected in `en` keeps the file of its `en`
translation protected. When this language is not served, or the master has no URL in it, the translation opens
nothing.

### Several owners

A file used by several owners is open as soon as one of them opens it. For example, a document of a library placed on
a protected page stays open to everyone, because the library is a public owner.

### Cost

The URLs are read from the index of the URLs: no query by file. The first use of a context not loaded yet loads it
(one query, or the cache).
