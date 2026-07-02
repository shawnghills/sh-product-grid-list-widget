# SH Product Grid & List Widget

[![WordPress Plugin Version](https://img.shields.io/badge/version-1.0.1-blue)](https://wordpress.org/plugins/sh-product-grid-list-widget/)
[![PHP](https://img.shields.io/badge/PHP-7.4%2B-purple)](https://www.php.net/)
[![WordPress](https://img.shields.io/badge/WordPress-6.0%2B-green)](https://wordpress.org/)
[![License](https://img.shields.io/badge/license-GPL--2.0--or--later-red)](https://www.gnu.org/licenses/gpl-2.0.html)

A lightweight, performance-optimized WordPress plugin for displaying WooCommerce products in **grid, masonry, or list layouts** — with built-in AJAX pagination, backend-driven skeleton loading, and full Elementor integration.

---

## ✨ Features

- **Backend Skeleton Loading** — Eliminates front-end rendering overhead with server-generated skeletons
- **AJAX Pagination** — Seamless page switching without full page reloads
- **Multiple Layouts** — Grid, masonry, and list layouts with smooth transitions
- **Elementor Widget** — Native Elementor widget support with editor mode detection
- **Quick View** — Built-in Quick View modal for product images
- **Responsive** — Adaptive grid columns; single-column on mobile for list layout
- **Performance Optimized** — Minimal DOM operations, debounced events, smart caching

---

## 📋 Requirements

| Requirement | Minimum |
|------------|---------|
| WordPress  | 6.0     |
| PHP        | 7.4     |
| WooCommerce| 7.0     |

> **Tested up to:** WordPress 7.0 · WooCommerce 10.4 · Elementor 3.35

---

## 🚀 Installation

1. Upload the `sh-product-grid-list-widget` folder to `/wp-content/plugins/`
2. Activate the plugin through the **Plugins** menu in WordPress
3. For Elementor users: add the **SH Product Grid & List** widget to your layout
4. No additional configuration required — the widget initializes automatically

---

## 🧩 Usage

### Elementor
1. Edit a page with Elementor
2. Search for **"SH Product Grid & List"** in the widget panel
3. Drag & drop into your layout
4. Configure categories, layout, pagination, and display options

### Shortcode *(optional)*
```php
echo do_shortcode('[sh_product_grid categories="12,15" layout="grid" columns="3"]');
```

---

## 🗂️ Layouts

| Layout   | Description                              |
|----------|------------------------------------------|
| `grid`   | Standard product grid with equal columns |
| `masonry`| Responsive masonry with column balancing |
| `list`   | Single-column with image + content rows  |

---

## ❓ FAQ

**Why is AJAX not triggering?**  
Check that the `data-nonce` attribute exists on the widget container. AJAX is temporarily disabled in Elementor edit mode for style preview.

**How do I enable pagination?**  
Set `enable_pagination` to `yes` in the widget settings. Controls will render automatically.

**Are custom layouts supported?**  
Yes — switch between grid, masonry, and list via the `layout` parameter.

**Compatible with WooCommerce?**  
Fully compatible with product data (name, price, category, image, short description, add-to-cart).

---

## 📁 Source Code

All original, unminified source files are included:

| Type | Path |
|------|------|
| JavaScript | `/assets/src/` |
| SCSS | `/assets/src/css/` |
| PHP | `/includes/` |
| Templates | `/templates/` |

Minified build files in `/assets/build/` are generated from these sources. No obfuscated or external closed-source code is used.

---

## 🔧 Development

```bash
# Install dependencies
composer install
npm install

# Build assets
npm run build

# Watch mode
npm run dev
```

---

## 📝 Changelog

### 1.0.1
- Tested compatibility up to WordPress 7.0

### 1.0.0
- Initial release
- Backend skeleton loader support
- AJAX pagination with page switching
- Grid, masonry, and list layouts
- Elementor widget integration
- Quick View modal support
- Responsive column balancing
- Optimized transitions and DOM operations

---

## 📄 License

[GPL-2.0-or-later](https://www.gnu.org/licenses/gpl-2.0.html) © [Shawn Hills](https://profiles.wordpress.org/shawnhills/)
