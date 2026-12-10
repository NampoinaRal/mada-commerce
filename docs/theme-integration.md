# Theme integration guide

MadaCommerce does not ship a theme and does not change the active theme. Its public components use the theme's fonts, colours and button styles. This guide explains where they appear on their own, and how to place them when a theme needs help.

The behaviour described here is checked by end-to-end tests with **Twenty Twenty-Five** (block theme) and **Storefront** (classic theme), at desktop and phone sizes.

## What MadaCommerce places on its own

| Component | Block themes | Classic themes |
|---|---|---|
| "Add to my selection" on a simple product page, with a quantity | In the WooCommerce "Add to cart form" block | Where WooCommerce prints its button (`woocommerce_simple_add_to_cart`) |
| "Add to my selection" on a variable product page, for the chosen variation | In the variation form of the "Add to cart form" block | In the variation form (`woocommerce_single_variation`) |
| "Add to my selection" in product lists (simple products) | In place of the WooCommerce "Add to cart button" block's button | In place of the list button (`woocommerce_loop_add_to_cart_link`) |
| Variable products in lists | "Choose options", a link to the product page | Same |
| "My selection" counter in the header | In place of the WooCommerce "Mini-Cart" block | Storefront: in place of the header cart and of the cart of the bar shown on phones. Other themes: see below |
| Contact cart page "My selection" | Created when MadaCommerce is installed | Same |

MadaCommerce also:

- sends visitors of the WooCommerce Cart and Checkout pages to the contact cart page;
- leaves those two pages out of automatic page lists (the "Page List" block, and the page menu of classic themes without a menu);
- does not load the WooCommerce cart fragments script, which would put an empty WooCommerce cart back in place of the counter.

The buttons in lists take the classes and inline style of the WooCommerce button they replace, so they look like the theme's buttons. On product pages they use the `button` and `wp-element-button` classes.

## Blocks and shortcodes

| Block | Shortcode | Use |
|---|---|---|
| "My selection" (`madacommerce/selection-count`) | `[madacommerce_selection_count]` | Link to the contact cart with the number of articles. For a header or a menu. |
| "Contact cart" (`madacommerce/contact-cart`) | `[madacommerce_contact_cart]` | The buyer's selection. Already on the "My selection" page. |
| "Add to my selection" (`madacommerce/add-to-selection`) | `[madacommerce_add_to_selection]`, or `[madacommerce_add_to_selection id="123"]` | The button for the product of the template, or for a given product. On a variable product it comes with the choice of options. |

The blocks are in the **Widgets** and **WooCommerce** categories of the editor and accept the theme's colour, typography and spacing settings.

Use the "Add to my selection" block only in templates that do not show the WooCommerce "Add to cart form" block, or the button will appear twice.

## Block themes

Nothing is needed when the theme uses the WooCommerce blocks: "Add to cart form" on product pages, "Add to cart button" in product lists, and "Mini-Cart" in the header.

If the header has no "Mini-Cart" block, add the "My selection" block to the header template part in **Appearance → Editor → Patterns → Header**.

## Classic themes

Most classic themes print their own cart link in the header. MadaCommerce replaces the one of Storefront; for another theme:

1. Hide the theme's cart link, using the theme's settings when it has some.
2. Place the counter with the `[madacommerce_selection_count]` shortcode in a widget area or in a menu. In a template of a child theme, use:

   ```php
   <?php echo do_shortcode( '[madacommerce_selection_count]' ); ?>
   ```

If a product page shows no "Add to my selection" button, the theme does not run the WooCommerce `woocommerce_single_product_summary` action: add `[madacommerce_add_to_selection]` to the product template of a child theme.

## Styling

The components use few rules of their own: layout and spacing only. Their classes can be styled from the theme or from **Appearance → Customize → Additional CSS**:

| Class | Element |
|---|---|
| `.madacommerce-selection-count` | Counter link; `.is-empty` when the selection is empty, `.is-header` in place of the Mini-Cart block |
| `.madacommerce-selection-count__label`, `.madacommerce-selection-count__number` | Counter text and number |
| `.madacommerce-add-to-selection` | Button wrapper; `.is-single` on product pages, `.is-loop` in lists, `.is-variable` in a variation form |
| `.madacommerce-add-to-selection__quantity` | Quantity field and its label |
| `.madacommerce-add-to-selection__button` | Button |
| `.madacommerce-add-to-selection__feedback` | Message shown after adding; `.is-error` when the options are missing |
| `.madacommerce-contact-cart`, `.madacommerce-contact-cart__item` | Contact cart and its lines |
| `.madacommerce-contact-cart__details`, `.madacommerce-contact-cart__name`, `.madacommerce-contact-cart__variation`, `.madacommerce-contact-cart__unit-price` | Product of a line: name, variation and unit price |
| `.madacommerce-contact-cart__quantity`, `.madacommerce-contact-cart__remove` | Quantity field of a line, with its label, and its "Remove" button |
| `.madacommerce-contact-cart__subtotal` | Subtotal of a line, empty when the line has no fixed price |
| `.madacommerce-contact-cart__summary`, `.madacommerce-contact-cart__total`, `.madacommerce-contact-cart__note` | Total, shown only when every line has a fixed price, and the note on indicative prices |
| `.madacommerce-contact-cart__send`, `.madacommerce-contact-cart__send-intro` | Sending area and its explanation, which says why the selection cannot be sent when the shop has no contact channel |
| `.madacommerce-contact-cart__channel` | "Send on WhatsApp" and "Send on Messenger" links, `.is-whatsapp` or `.is-messenger`, with the `wp-element-button` and `button` classes of the theme's buttons; disabled buttons while they cannot be used |
| `.madacommerce-contact-cart__copy`, `.madacommerce-contact-cart__copy-text`, `.madacommerce-contact-cart__copy-button` | Summary to copy by hand, shown when the clipboard cannot be used or when a WhatsApp message is too long |
| `.madacommerce-contact-cart__status` | Message shown after a change, such as a removed line or a copied summary |

Keep the message areas visible: screen readers announce what they say after each addition, removal, refused quantity or copy.

## Message sent to the shop

The buyer sends the selection through the channels the Owner enabled in MadaCommerce > Settings: WhatsApp opens with the message pre-filled, and Messenger opens with the message copied to the clipboard. The message is plain text: an introduction naming the shop, the numbered products with their quantity and, when they have a fixed price, their unit price and subtotal, the total when every product has a fixed price, then an optional closing text.

The `madacommerce_contact_cart_message` filter changes the introduction and the closing text. The product lines and the total cannot be changed:

```php
add_filter(
	'madacommerce_contact_cart_message',
	static function ( array $template, string $shop_name ): array {
		$template['closing'] = 'Misaotra!';
		return $template;
	},
	10,
	2
);
```

## JavaScript

The public script has no framework and is loaded only on pages that show a component. The selection is kept in the buyer's browser (`localStorage`, key `madacommerce_cart`); nothing is sent to the server before the buyer sends the selection. Caching plugins can cache every public page: the counter and the contact cart are filled in the browser.
