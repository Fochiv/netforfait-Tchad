---
name: NetForfait Tchad product requirements
description: User-stated audience, branding, country, and payment-provider constraints for the Chad data-bundle shop.
---

The product is NetForfait Tchad, serving customers in Chad. Keep the customer purchase flow simple and mobile-first, offer Airtel Money and Moov Money only when supported for Chad, do not impose time-based purchase-count limits, and never identify the payment aggregator in customer-facing screens. Preserve the existing PHP and MySQL-for-Hostinger setup.

**Why:** The user asked to rebrand the site for Chad, use Airtel and Moov for Chad payments, allow repeated purchases to the same number without a time-based quota or prior-attempt warning, present activation as a customer status, and retain MySQL for Hostinger.

**How to apply:** Preserve these constraints when changing customer pages, checkout, or payment messaging; keep each individual order idempotent but do not block or warn solely because the same number has an earlier uncertain attempt. Tell customers that activation is pending without describing who performs it. Check BizConnectPay's current TD/XAF service catalogue before enabling collection methods.
