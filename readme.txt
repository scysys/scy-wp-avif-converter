=== Scy: AVIF Converter ===
Contributors: scysys  
Donate link: https://buy.stripe.com/6oU8wR5NebIy9Rb4sB3F600
Tags: avif, image optimization, performance, media, images  
Requires at least: 5.0  
Tested up to: 6.7  
Requires PHP: 8.1  
Stable tag: 1.0.0
License: The MIT License
License URI: https://opensource.org/licenses/MIT

AVIF Converter automatically converts uploaded images to AVIF format and serves them dynamically.

== Description ==

AVIF Converter automatically converts uploaded images to modern AVIF format and serves them dynamically, improving website performance and page load speed with superior compression and visual quality.

**Key Features:**

* Automatically converts uploaded `.jpg`, `.jpeg`, and `.png` images to AVIF.
* Displays AVIF conversion status in the media library.
* Scheduled conversion via WordPress cron job (default: hourly).
* Manual regeneration of all images via the admin interface.
* Customizable settings for conversion method, quality, and cron frequency.
* Supports `GD` and `Imagick` for conversion.
* Uses efficient AVIF encoding for smaller image sizes with excellent quality.

== Installation ==

1. Download the plugin and upload it to your WordPress installation via the **Plugins** page.  
2. Activate the plugin through the **Plugins** page in WordPress.  
3. Configure the plugin settings via **Settings > AVIF Converter**.

== Frequently Asked Questions ==

= What image formats are supported? =  
The plugin supports `.jpg`, `.jpeg`, and `.png` formats for conversion to AVIF.

= Does it require special PHP versions? =  
Yes, AVIF support requires PHP **8.1 or higher**, with GD or Imagick compiled with AVIF support.

= How often does the plugin check for new images? =  
By default, the plugin uses a WordPress cron job to check for new images hourly. You can change the frequency in the plugin settings.

= Can I regenerate all images manually? =  
Yes, you can regenerate all images via the **Regenerate All Images** button on the plugin’s settings page.

== Screenshots ==

1. **Settings page** – Configure conversion method, quality, and cron frequency.  
2. **Media library column** – Displays the AVIF conversion status of each image.  
3. **Regeneration tool** – Manually regenerate all images.

== Changelog ==

= 1.0.0 =
* Initial release

== Upgrade Notice ==

= 1.0.0 =
Initial release.
