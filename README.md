# WooCommerce SimpleCirc Integration

Automatically syncs new subscription purchases from WooCommerce into SimpleCirc — no manual data entry required.

---

## Overview

When a customer completes a purchase on any of your three WooCommerce stores, this plugin:

1. Looks up the customer in SimpleCirc by email address
2. Creates a new SimpleCirc subscriber if they don't already exist
3. Creates (or renews) their subscription with the correct number of issues, postage type, and auto-renew preference
4. Adds a private note to the WooCommerce order with the SimpleCirc account ID for reference

The same plugin is installed on all three stores. Each store is configured independently with its own region and postage IDs.

---

## Requirements

- WordPress
- WooCommerce
- A SimpleCirc account with API access

---

## Installation

1. Download the `wc-simplecirc.zip` file
2. In your WordPress admin go to **Plugins → Add New → Upload Plugin**
3. Upload the ZIP and click **Install Now**
4. Click **Activate Plugin**
5. Repeat on each of your three stores

---

## Configuration

### Step 1 — API credentials

Go to **WooCommerce → Settings → SimpleCirc** and fill in:

| Setting | Value |
|---|---|
| **API Token** | Found in SimpleCirc → Account Settings → API tab |
| **Publication ID** | Pre-filled as `5146` (Performance VW) — confirm this matches your SimpleCirc account |

Click **Test API Connection** to confirm the credentials are working before proceeding.

---

### Step 2 — Region & Postage IDs

Still on the SimpleCirc settings page, scroll to the **Region & Postage IDs** section.

Select the **Store Region** for this store, then enter the three postage IDs for that region. Postage IDs are found in SimpleCirc → Account Settings → API tab.

Do this once per store:

**UK Store**
| Setting | Value |
|---|---|
| Store Region | United Kingdom |
| Postage ID — Print | *(UK Print postage ID)* |
| Postage ID — Digital | *(UK Digital postage ID)* |
| Postage ID — Print + Digital | *(UK Print+Digital postage ID)* |

**EU Store**
| Setting | Value |
|---|---|
| Store Region | European Union |
| Postage ID — Print | *(EU Print postage ID)* |
| Postage ID — Digital | *(EU Digital postage ID)* |
| Postage ID — Print + Digital | *(EU Print+Digital postage ID)* |

**USA/Canada/RoW Store**

This store serves two sub-regions, each with their own postage IDs. The plugin automatically selects the correct set based on the customer's billing country — US and Canada use the USA/Canada IDs, everywhere else uses Rest of World.

| Setting | Value |
|---|---|
| Store Region | USA / Canada / Rest of World |
| Rest of World — Postage ID — Print | *(RoW Print postage ID)* |
| Rest of World — Postage ID — Digital | *(RoW Digital postage ID)* |
| Rest of World — Postage ID — Print + Digital | *(RoW Print+Digital postage ID)* |
| USA/Canada — Postage ID — Print | *(US/CAN Print postage ID)* |
| USA/Canada — Postage ID — Digital | *(US/CAN Digital postage ID)* |
| USA/Canada — Postage ID — Print + Digital | *(US/CAN Print+Digital postage ID)* |

> **Note:** The USA/Canada postage ID fields only appear in the settings when the Store Region is set to *USA / Canada / Rest of World*.

Click **Save changes** when done.

---

### Step 3 — Configure your subscription products

Each store should have 6 subscription products. For each one, open the product in WooCommerce, go to the **General** tab, and scroll down to the **SimpleCirc Subscription** section.

Set the **Subscription Type** and **Subscription Duration** dropdowns as follows:

| Product name (example) | Subscription Type | Subscription Duration |
|---|---|---|
| Print Subscription — 1 Year | Print | 12 issues (1 year) |
| Print Subscription — 3 Months | Print | 3 issues (3 months) |
| Digital Subscription — 1 Year | Digital | 12 issues (1 year) |
| Print + Digital — 1 Year | Print + Digital | 12 issues (1 year) |

The 3-month option is available for Print only. Digital and Print + Digital are annual only.

Save each product when done.

---

## Customer experience — Auto-renew

At checkout, customers will see a pre-ticked checkbox just above the Place Order button:

> ☑ **Automatically renew my subscription**
> *Your subscription will be renewed automatically when it expires. You can cancel at any time.*

This checkbox only appears when the cart contains a subscription product. If the customer leaves it ticked, `auto_renew: 1` is sent to SimpleCirc. If they untick it, `auto_renew: 0` is sent and SimpleCirc will not automatically renew their subscription.

---

## Viewing sync status on an order

Open any order in WooCommerce Admin. If the order contained a subscription product, you'll see a blue info bar below the billing address showing:

- The SimpleCirc **account ID** for that subscriber
- Whether **auto-renew** is on or off for that order

---

## Logs

All API activity is written to **WooCommerce → Status → Logs**. Select `simplecirc` from the log source dropdown to filter. This is the first place to check if a sync appears not to have worked.

---

## Manual sync

If an order failed to sync (e.g. due to a temporary API outage), you can retry it manually at any time:

1. Open the order in WooCommerce Admin
2. Find the **Order actions** dropdown in the top-right panel
3. Select **"Sync to SimpleCirc"** and click the arrow button

The plugin will also automatically schedule one retry 5 minutes after any failed sync attempt.

---

## FAQ

**What if the customer already exists in SimpleCirc?**
The plugin looks them up by email address. If they're found, it creates a new subscription (or extends their existing one) under their existing account — no duplicate subscribers are created.

**What if the API call fails?**
A retry is automatically scheduled for 5 minutes later. You can also trigger a manual sync from the order screen. All failures are logged under WooCommerce → Status → Logs.

**Does this handle subscription renewals?**
No — renewals are handled entirely by SimpleCirc. This plugin only fires when a new purchase is made through WooCommerce.

**What does auto-renew actually do?**
It passes the customer's preference to SimpleCirc via the `auto_renew` field. When set to on, SimpleCirc will automatically process the renewal when the subscription expires. When off, the subscriber will receive renewal reminders but will not be automatically charged.

**Can I have different postage IDs per product?**
Postage is determined by region + subscription type (Print / Digital / Print+Digital). Since each store serves one region, the three postage IDs configured in the settings cover all cases. There is no need for per-product postage overrides.

**The Publication ID is pre-filled — should I change it?**
The Publication ID is pre-filled as `5146` which is the Performance VW publication ID in SimpleCirc. You should confirm this matches what you see in SimpleCirc → Account Settings → API tab, but it should not need to be changed.
