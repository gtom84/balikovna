# Odbavení balíků pro Českou Poštu pro WooCommerce

> WooCommerce integration for Česká Pošta B2B API — ship, track, and print labels directly from your store.

---

## 🚀 Overview

Odbavení balíků pro Českou Poštu pro WooCommerce connects your WooCommerce store to the Česká Pošta B2B API (ZSKService & ZSKSService), enabling shipping workflows from Wordpress backend.

From order fulfillment to label printing and shipment tracking — everything is handled directly inside your WordPress admin.

---

## ✨ Key Features

### 📦 Shipping Automation
- Send WooCommerce orders to Česká Pošta in one click
- Support for multiple parcel types (DR, NB, BA, BB, DV, RR)

### 📍 Tracking & Visibility
- Real-time shipment tracking via API
- Full tracking history per order
- Status synchronization inside WooCommerce

### 🖨️ Label Generation
- Generate shipping labels as PDF
- Multiple formats supported:
  - A4
  - A6
  - Zebra printer format
  - Standalone label layout

### 💰 Checkout & Delivery Options
- Cash on Delivery (COD) support
- Balíkovna frontend selection (v1.1.0+)

### 🧠 Smart Data Handling
- WooCommerce-native order integration
- HPOS compatible

---

## 🔐 API & Security

Integrates with Česká Pošta B2B API:

- ZSKSService → shipment submission
- ZSKService → tracking

Authentication uses HMAC-SHA256 signature-based security.

---

## ⚙️ Requirements

- WordPress ≥ 6.2
- WooCommerce ≥ 5.3
- PHP ≥ 7.4
- Active Česká Pošta B2B contract

---

## 📦 Installation

1. Upload plugin to `/wp-content/plugins/`
2. Activate in WordPress admin
3. Configure under WooCommerce → Česká Pošta

---

## 🔧 Configuration

Set up:
- API Token
- Secret Key
- Contract ID
- Customer ID
- Sender details
- Label format

---

## 📡 Workflow

1. Send order → Česká Pošta
2. Generate label (PDF)
3. Track shipment status

---

## 🧩 Supported Parcel Types

DR, NB, BA, BB, DV, RR

---

## 🧪 Environments

- Test mode
- Production mode

---

## 📈 Changelog

### v1.1.0
- Added Balíkovna frontend selection

### v1.0.0
- Initial release
- Shipment submission
- Tracking integration
- Label printing
- HPOS support

---

## 📄 License

GPLv2 or later
