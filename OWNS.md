# What this plugin owns

What every site we run needs: site identity, company pages, form protection, AI accounts, payments, speed and debugging.

- `namespace HWS\BaseTools`: its own code.
- `hws-base-tools/v1`: its own REST address.
- `hws_base_tools_form_blocks`: its own table of blocked form entries.
- `api.stripe.com`: Stripe; only this plugin sends requests to it.
- `api.smtp2go.com`: SMTP2GO; only this plugin sends requests to it.

## How to call it

- Call `HWS\BaseTools\Payments\Stripe`: payments through Stripe.
- Call `HWS\BaseTools\FormProtection\BotCheck`: the bot check of a form.
- Call `HWS\BaseTools\SiteProfile\SiteIdentity`: the site's name and identity.
- Call `HWS\BaseTools\CompanyPages\CompanyFacts`: the facts about the company.
- Call `HWS\BaseTools\ContentTypes\SharedContentTypes`: the content types several plugins share.
- Call `HWS\BaseTools\UserImpersonation\UserImpersonationFeature`: viewing the site as another user.
