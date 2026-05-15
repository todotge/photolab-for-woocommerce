---
name: woocommerce-docs
description: >
  Comprehensive WooCommerce documentation reference for building integrations and extensions.
  Use this skill whenever working with WooCommerce APIs, creating or managing products programmatically,
  handling orders, managing customers, using the REST API, extending WooCommerce with hooks/filters,
  or looking up WooCommerce PHP classes and functions. Trigger for any question about WooCommerce
  behavior, data structures, endpoints, or PHP APIs — even if the user doesn't say "WooCommerce docs"
  explicitly. Also use for Store API, Payment Gateway API, Shipping API, Settings API, and webhooks.
---

# WooCommerce Documentation Reference

Three reference files are bundled. Load only the one(s) relevant to the task — they are large.

## Reference Files

| File | Contents | When to load |
|------|----------|--------------|
| `references/woo_docs.md` | General WooCommerce developer docs: REST API overview, Store API, Settings API, Payment Gateway API, Shipping API, extensibility patterns | Architecture questions, Store API, extending WooCommerce |
| `references/woo_rest_api_docs.md` | Full WooCommerce REST API reference (v3): authentication, all endpoints with request/response examples | REST API usage, endpoint parameters, authentication |
| `references/woo_code_reference.md` | WooCommerce PHP code reference: internal functions and their signatures | PHP-level integration, helper functions, internal WC APIs |

## Key Topics by File

### woo_docs.md
- Getting started with WooCommerce APIs
- WC REST API vs Store API (authenticated vs unauthenticated)
- Store API: Cart, Checkout, Products endpoints
- Extending Store API (custom fields, formatters)
- Settings API, Payment Gateway API, Shipping Method API, Payment Token API

### woo_rest_api_docs.md
- Authentication: API keys, OAuth, application auth endpoint
- Request/response format, pagination, errors
- **Products**: CRUD, variations, attributes, categories, tags
- **Orders**: lifecycle, line items, metadata, order notes
- **Customers**: billing/shipping addresses
- **Coupons**: discount types, usage limits
- **Shipping**: zones, methods, classes
- **Webhooks**: registration, delivery, topics
- System status, reports, taxes, payment gateways

### woo_code_reference.md
- PHP helper function signatures (`wc_get_product`, `wc_create_order`, etc.)
- Since/deprecated tags
- CSV importer mapping functions

## Usage Pattern

1. Identify which area the question touches (REST API? PHP class? Store API?)
2. Load the matching reference file
3. Search for the relevant section (endpoint name, class, function)
4. Return accurate signatures, parameters, and examples from the docs
