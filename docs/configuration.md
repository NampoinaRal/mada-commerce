# Configuration guide

This guide is for the people who run the shop once MadaCommerce is installed: the shop Owners, and the WordPress administrator who sets the site up. The [installation guide](installation.md) covers the installation itself.

## Who does what

MadaCommerce has its own roles, separate from the WordPress roles.

| Who | What they manage | Where |
|---|---|---|
| WordPress administrator | Configuration checks, designation of Owners, contact cart page, uninstallation option | **Settings → MadaCommerce** |
| **Owner** | Everything below, plus the shop settings and the members | **MadaCommerce** menu, mobile app |
| **Collaborator** | Catalogue: products, variations, categories, attributes and images | **MadaCommerce** menu, mobile app |

Being a WordPress administrator gives no MadaCommerce role: an administrator who also runs the shop designates themselves as Owner. A shop always keeps at least one active Owner.

## Administrator setup screen

**Settings → MadaCommerce** is reserved for WordPress administrators.

### Configuration

The list of checks MadaCommerce needs. MadaCommerce never changes WooCommerce settings itself: fix a failed check in **WooCommerce → Settings** (currency MGA, 0 decimals) or on this screen. While the WooCommerce checks fail, the catalogue cannot be edited, from WordPress Admin or from the app.

### Shop Owners

- **First Owner:** select the user who runs the shop, tick the confirmation and click **Designate the first Owner**.
- **Ownership recovery:** when the Owners lost access to their account or are no longer available, the administrator designates an existing user as an additional Owner. This gives no WordPress privilege. The new Owner can then manage the other members.

### Contact cart page

The "My selection" page, created on activation, is where buyers review and send their selection. If it was deleted, **Create the contact cart page** creates it again. The page is an ordinary page holding the "My selection" block: its title, address and content around the block can be changed like any page.

### Uninstallation

**Delete all MadaCommerce data** decides what happens when the plugin is deleted. It is unticked by default, so that deleting the plugin by mistake loses nothing. See [Deactivate and uninstall](installation.md#deactivate-and-uninstall).

## The MadaCommerce menu

Members find the **MadaCommerce** menu in WordPress Admin. Each person sees only the screens of their role.

| Screen | Owner | Collaborator |
|---|---|---|
| Overview | Yes | Yes |
| Catalogue | Yes | Yes |
| Settings | Yes | No |
| Members | Yes | No |

**Overview** shows the member's role and the configuration status of the shop.

## Shop settings

**MadaCommerce → Settings**, for Owners.

| Setting | Use | Format |
|---|---|---|
| Shop name | Names the shop in the message buyers send | Text, required |
| WhatsApp | Enables "Send on WhatsApp" on the "My selection" page | Number in international format, for example `261340000000`. Spaces, dashes, dots, brackets and a leading `+` or `00` are removed. |
| Messenger | Enables "Send on Messenger" | A link to the shop's Messenger conversation: `https://m.me/…`, `https://www.messenger.com/…` or `https://www.facebook.com/…` |

Each channel has a switch. A channel can be enabled only once its number or link is filled in. When no channel is enabled, the "My selection" page explains to buyers that the selection cannot be sent yet: enable at least one channel before announcing the shop.

What the buyer sends:

- **WhatsApp** opens a conversation with the shop's number, the message already written.
- **Messenger** copies the message to the buyer's clipboard, then opens the shop's Messenger link: the buyer pastes it.

The message lists the products, their quantities and, for fixed prices, the unit prices, subtotals and total. A developer can change its introduction and closing text: see the [theme integration guide](theme-integration.md#message-sent-to-the-shop).

## Members and invitations

**MadaCommerce → Members**, for Owners. The screen has two tabs.

### Inviting a Collaborator

1. Click **Invite a collaborator** and enter the person's email address.
2. MadaCommerce sends an email with a link, valid for **seven days**.
3. The person opens the link:
   - if the address already has an account on the site, they log in with it and accept;
   - otherwise they create their account on the spot and receive the usual WordPress email to choose a password.
4. They become an active Collaborator, and find the **MadaCommerce** menu in WordPress Admin and in the app.

On the **Invitations** tab, an Owner can **resend** a pending or expired invitation (a new link valid for seven more days; the previous link stops working) or **cancel** it. Invited people always start as Collaborators; an Owner can make them Owner afterwards.

### Managing members

On the **Members** tab, an Owner can:

| Action | Effect |
|---|---|
| **Make Owner** / **Make Collaborator** | Changes the member's role. |
| **Deactivate** | Suspends the member's access. Their mobile sessions are closed. They keep their WordPress account and can be reactivated. |
| **Reactivate** | Gives the access back, with the same role. |
| **Revoke the access** | Removes the member from the shop. Their mobile sessions are closed. Their WordPress account and their content are kept; inviting them again makes them a member again. |

An Owner cannot change their own role, status or access: another Owner does it. The last active Owner can be neither demoted, deactivated nor removed, and WordPress refuses to delete their account: make another member Owner first.

### Each member's profile

Each member manages their own name, email address and language from the app. A new email address takes effect only once the member confirms it through the link sent to that address. The password is changed or reset with the usual WordPress tools; this closes all the member's mobile sessions.

## Catalogue

**MadaCommerce → Catalogue**, for Owners and Collaborators, with three tabs: **Products**, **Categories** and **Attributes**. The mobile app offers the same operations, with the same rules.

### Products

| Field | Rules |
|---|---|
| Name | Required. |
| Description | Optional. |
| Price | **Fixed price**: a whole number of ariary greater than zero, without decimals, shown as "35 000 Ar". **Price on request**: no price is shown, nor any mention. There are no sale prices. |
| Reference (SKU) | Optional, unique in the catalogue. |
| Visible in the shop | On by default: saving a new product puts it on the site. Turn it off to keep the product as a **draft**, which only members see. |
| Categories | Any number. Without a category, the product goes to the shop's default category. |
| Product image and gallery | JPEG, PNG or WebP, up to 10 MB. |

**Delete** moves the product to the WordPress trash; its images are kept. The product can be restored from **Products → Trash** in WooCommerce.

### Variable products

A product with options, such as sizes or colours, is a **variable product**:

1. Under **Attributes**, add a shop attribute (for example "Size") and choose the values the product comes in. A **custom attribute** can also be written for this product only.
2. Under **Variations**, add one variation per combination sold, with its own price mode (fixed or on request), reference and image. "Any size" covers every value of an attribute.

A variable product has no price of its own: its price is the one of the chosen variation. On the site it shows the range of its fixed prices, or nothing when all are on request. It can be published only once it has at least one valid variation: a new variable product stays a draft until then, and is published as soon as its first valid variation is saved, unless a member turned "Visible in the shop" off.

### Categories

Categories can have sub-categories, a description and an image. Two categories at the same level cannot have the same name. A category that still holds products or sub-categories cannot be deleted: move them first. The default category cannot be deleted.

### Attributes

Shop attributes (for example "Size", with the values "S", "M", "L") are shared by all products. An attribute or a value still used by a product or a variation cannot be deleted.

### Images

Images are WordPress media. An image still used by a product, a category or a page cannot be deleted from MadaCommerce.

### Products edited in WooCommerce

The catalogue stays ordinary WooCommerce content, so products can still be edited in **Products** (WooCommerce). WooCommerce allows things MadaCommerce does not, such as sale prices, prices with decimals or other product types. The WooCommerce product list then shows a **MadaCommerce** column:

| Status | Meaning |
|---|---|
| Compatible | The product follows the catalogue rules. |
| Compatible, with warnings | The product follows the rules, but some of its variations do not. |
| Incompatible | The product breaks a rule. MadaCommerce shows it but refuses to edit it until it is fixed in WooCommerce. |

MadaCommerce never corrects these products on its own. The column names the problem: unsupported product type, price with decimals or not above zero, product on request with a price, sale price, variable product with its own price, variations whose options do not match the product, published variable product without a valid variation, or the number of variations that break the rules.

## On the public site

MadaCommerce works with the active theme, block or classic:

- "Add to my selection" replaces the WooCommerce purchase buttons;
- the "My selection" counter replaces the theme's cart icon;
- the buyer's selection is kept in their own browser, without an account.

The [theme integration guide](theme-integration.md) explains how to place these components when a theme needs help, and how to style them.

## Mobile app

Members sign in to the MadaCommerce app with their WordPress email address and password. Each device where they sign in opens a **session**, which they can see and close from the app. A session ends:

- after 30 days without use;
- when the member logs out, or closes it from another device;
- when their password changes;
- when an Owner deactivates them or revokes their access.

After several failed logins, MadaCommerce makes the account wait before the next try, for a few minutes at first, then longer, at most an hour. No account is ever locked for good.
