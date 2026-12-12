![OpenVault Spam Shield with reCAPTCHA for Elementor Forms](.github/assets/banner.png)

# OpenVault Spam Shield with reCAPTCHA for Elementor Forms

[![WordPress.org](https://img.shields.io/wordpress/plugin/v/openvault-spam-shield-with-recaptcha-for-elementor?label=wordpress.org)](https://wordpress.org/plugins/openvault-spam-shield-with-recaptcha-for-elementor/) [![Active installs](https://img.shields.io/wordpress/plugin/installs/openvault-spam-shield-with-recaptcha-for-elementor)](https://wordpress.org/plugins/openvault-spam-shield-with-recaptcha-for-elementor/) ![WordPress](https://img.shields.io/badge/WordPress-5.8%2B-21759b) ![PHP](https://img.shields.io/badge/PHP-7.4%2B-777bb4) ![License](https://img.shields.io/badge/license-GPL--2.0--or--later-blue)

Google reCAPTCHA (v2 checkbox, v2 invisible or v3) for Elementor Pro v4 (atomic) forms, verified on the server.

**[Install from wordpress.org](https://wordpress.org/plugins/openvault-spam-shield-with-recaptcha-for-elementor/)** · [Plugin page and docs](https://openvault.pro/plugins/openvault-spam-shield-with-recaptcha-for-elementor?utm_source=github&utm_medium=readme&utm_campaign=openvault-spam-shield-with-recaptcha-for-elementor) · [All OpenVault plugins](https://openvault.pro/plugins?utm_source=github&utm_medium=readme&utm_campaign=openvault-spam-shield-with-recaptcha-for-elementor) · [Reviews](https://wordpress.org/support/plugin/openvault-spam-shield-with-recaptcha-for-elementor/reviews/) · [Support forum](https://wordpress.org/support/plugin/openvault-spam-shield-with-recaptcha-for-elementor/)

## Description

Elementor Pro v4 atomic forms have no built-in CAPTCHA. This plugin adds Google
reCAPTCHA to every atomic form on the site and checks the token on the server
through the `elementor_pro/atomic_forms/spam_check` filter, so a bot that skips
the browser still gets blocked.

Features:

* reCAPTCHA v2 checkbox, v2 invisible or v3 (score based).
* Automatic on every v4 atomic form: no field to add.
* Server-side verification of every submission.
* Optional notice with the Google privacy and terms links when the badge is hidden.

Requires Elementor Pro with v4 atomic forms. Settings live in *Settings > Spam Shield*.

## Screenshots

![An Elementor v4 form protected by reCAPTCHA v3: no badge, just Google's legal notice under the button.](.github/assets/screenshot-1.png)
*An Elementor v4 form protected by reCAPTCHA v3: no badge, just Google's legal notice under the button.*

![Settings screen: version, keys, score threshold and action.](.github/assets/screenshot-2.png)
*Settings screen: version, keys, score threshold and action.*

## Installation

1. Install the plugin from the Plugins screen, or upload its folder to `/wp-content/plugins/`.
2. Activate the plugin. Elementor Pro must be active.
3. Create reCAPTCHA keys at https://www.google.com/recaptcha/admin for your domain.
4. Enter the Site Key and Secret Key in *Settings > Spam Shield* and pick the reCAPTCHA version.

## FAQ

### Does it work with the classic Elementor form widget?

No. The classic form widget has its own reCAPTCHA integration in Elementor Pro. This plugin covers v4 atomic forms.

### What happens if the keys are missing?

Nothing is blocked: forms keep working without protection until you add the keys.

## More from OpenVault

- **[OpenVault Pro](https://openvault.pro/pricing?utm_source=github&utm_medium=readme&utm_campaign=openvault-spam-shield-with-recaptcha-for-elementor)**: every plugin in the catalogue, updated from your WordPress dashboard.
- **[AI Alt Text & Image Renamer](https://openvault.pro/plugins/openvault-ai-image-renamer?utm_source=github&utm_medium=readme&utm_campaign=openvault-spam-shield-with-recaptcha-for-elementor)**: alt text and SEO filenames for your media library, written by a vision model (OpenAI, Anthropic or Gemini). Free + Pro.
- **[AI Translator for WPML](https://openvault.pro/plugins/openvault-ai-translator-for-wpml?utm_source=github&utm_medium=readme&utm_campaign=openvault-spam-shield-with-recaptcha-for-elementor)**: translate your WordPress site with AI through WPML, with translation memory and cost per language.

Also on wordpress.org: [Cloudflare Turnstile for Elementor Forms](https://wordpress.org/plugins/openvault-human-check-for-elementor-forms/), [Mega Menu for Elementor](https://wordpress.org/plugins/openvault-mega-menu-for-elementor/), [Icon Button for Elementor](https://wordpress.org/plugins/openvault-icon-button-for-elementor/), [Mobile Carousel for Elementor](https://wordpress.org/plugins/openvault-mobile-carousel-for-elementor/), [Read More](https://wordpress.org/plugins/openvault-read-more/).

All our wordpress.org plugins: [profiles.wordpress.org/openvault](https://profiles.wordpress.org/openvault/).

The changelog is in [readme.txt](readme.txt). Issues and pull requests are welcome.

Made by [OpenVault](https://openvault.pro?utm_source=github&utm_medium=readme&utm_campaign=openvault-spam-shield-with-recaptcha-for-elementor). Not affiliated with WordPress, Elementor or WPML; their names are trademarks of their owners.
