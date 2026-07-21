# FroshAI — Prioritized Improvement Roadmap

**Date:** 2026-07-21
**Scope:** [FriendsOfShopware/FroshAI](https://github.com/FriendsOfShopware/FroshAI) — experimental provider-agnostic AI toolkit for Shopware 6.7/6.8.

## Current state (baseline, verified from repo @ commit Jul 2026)

- Providers: OpenAI (API key + ChatGPT/Codex device login), Google Gemini, OpenAI-compatible endpoints (Ollama, LM Studio, OpenRouter, Azure).
- Capabilities: text generation, image generation, image editing. The `Capability` enum **already declares** `Embeddings`, `ToolCalling`, `StructuredOutput`, `Reasoning`, `Vision` — but no implementations or features use them yet.
- Merchant features (`FeatureId`): product title, description (HTML), SEO fields, image gen/edit. Plus playground and usage log (tokens/duration, CSV export, no prompts stored).
- Repo traction: 2 stars, no open issues — still pre-adoption; feature breadth and store presence matter more than polish right now.

## Competitive landscape (what we're up against)

- **Shopware AI Copilot** (commercial, requires "Commercial Extension" / Rise+): Shopping-Experiences content + translation, image keyword assistant, product properties, custom checkout message, review summary, customer classification, export assistant, review translation, description assistant, search-by-context, search-by-image, text-to-image ([docs.shopware.com](https://docs.shopware.com/en/shopware-6-en/features/shopware-rise/shopware-ai)). As of SCD 2026, Copilot is going **agentic** (executes actions, coordinates agents) and Shopware ships **Agentic Commerce feeds (OpenAI product feed)** in 6.7.9/6.7.10 ([press release](https://www.shopware.com/en/press/press-releases/shopware-community-day-2026-shopware-becomes-the-open-commerce-infrastructure-for-the-agentic-era/), [May 2026 release news](https://www.shopware.com/en/news/shopware-6-release-news-may-2026/)).
- **Store plugins** (all paid, single-provider, single-feature): "AI Shop-Assistent / OpenAI – ChatGPT" (bilob), "ChatGPT – Product/Category Description with AI" (bilob), "ChatGPT – AI texts for categories/products/SEO" (crays), PIT Solutions AI Content Generator ([store.shopware.com search](https://store.shopware.com/en/search?sSearch=AI)).
- **Community plugins** (GitHub): `borisdeluxe/falara-shopware` (AI translation, multi-provider), `gazi04/ai-review-response` (review reply drafts), `MichaelBarabanov/AiProductDescription` (Claude/ChatGPT descriptions), `astrotmo/AiCommerceAssistant` (storefront chat assistant).

**Gap analysis:** Shopware Copilot is paywalled (Rise+) and closed; store plugins are narrow and OpenAI-only. FroshAI's wedge: **free, open, provider-agnostic foundation + features for Community Edition merchants** who get no Copilot, plus a **stable `AiClient` facade other plugin devs can build on** (no competitor offers this).

---

## P0 — next 1–2 releases (adoption drivers)

| # | Item | Rationale | Effort |
|---|------|-----------|--------|
| 1 | **Anthropic Claude native provider** (Messages API) | Most-requested model family after OpenAI; contract docblock already references "Anthropic Messages"; Claude is strong at long-form catalog copy. | **M** |
| 2 | **Bulk generation for products** (queue-based, via message bus) | Every merchant ask; single-product modal doesn't scale to catalogs; store plugins charge for this. Reuse existing generators + Shopware message queue. | **M** |
| 3 | **Category & manufacturer copy generation** | Copilot only does products + Shopping Experiences; category/SEO landing text is an unclaimed, high-SEO-value gap. Same generator pattern, new DAL entity context. | **S** |
| 4 | **Structured output / JSON mode in `AiClient`** | Enum case exists; unlocks reliable property suggestion, attribute extraction, SEO JSON. Provider-agnostic via OpenAI `response_format`, Gemini `responseSchema`, Claude tool-use fallback. | **M** |
| 5 | **Mistral provider** (OpenAI-compatible-ish, EU-hosted) | EU data-residency selling point for German merchant base; near-free via existing OpenAI-compatible client + preset, or thin native client. | **S** |
| 6 | **Review summary feature** (per-product, publishable snippet) | Proven merchant value (Copilot has it behind paywall); simple prompt over review DAL collection; bring it to CE shops. | **S** |

## P1 — differentiators (next quarter)

| # | Item | Rationale | Effort |
|---|------|-----------|--------|
| 7 | **Streaming responses** (SSE → admin UI) | Playground and long descriptions feel instant; all three/four providers support SSE; big UX win, moderate plumbing (MERCE/admin websocket or streamed controller). | **M** |
| 8 | **Embeddings capability + product similarity / semantic admin search** | Enum case exists; foundation for RAG features; differentiates vs. all store plugins. Needs vector storage story (MySQL `VECTOR` isn't there — use filesystem/SQLite or external Qdrant/pgvector). | **L** |
| 9 | **Translation feature** (products, categories, reviews across language chains) | Copilot's is paywalled; falara-shopware proves demand; FroshAI's multi-provider base makes this trivially better (Gemini/Claude long-context for bulk). | **M** |
| 10 | **Admin chat assistant** ("ask FroshAI") with tool-calling over Shopware docs/data | Tool-calling enum exists; start read-only (order/customer/product lookup tools) to sidestep Copilot's agentic push; Copilot blocks PII — FroshAI is self-hosted so merchants choose their own policy. | **L** |
| 11 | **Product properties/attributes suggestion** (builds on #4) | Copilot parity feature, high daily utility, easy once structured output lands. | **S** |
| 12 | **Vision capability wiring** (product image → alt text, keywords, description-from-photo) | Enum case exists; Gemini/Claude/GPT-4o all multimodal; alt-text generation is an SEO/accessibility checkbox merchants love. | **M** |

## P2 — strategic bets (later / experimental)

| # | Item | Rationale | Effort |
|---|------|-----------|--------|
| 13 | **RAG over shop data** (storefront shopping assistant grounded in catalog) | Customer-facing assistants are where agencies charge 4-figure builds (qualimero.com); needs #8 first; storefront scope creeps beyond "toolkit" — ship as optional module. | **L** |
| 14 | **Image model breadth** (Gemini Imagen edit, GPT-image-1 variants, background removal for product shots) | Image edit already shipped; background removal / lifestyle-scene compositing is the actual merchant ask for product media. | **M** |
| 15 | **Order/customer insights reports** (scheduled AI digest: top sellers, churn signals, support-tone analysis) | "AI export assistant"-style value without Copilot; scheduled task + prompt template; risk of overlapping Copilot's agentic roadmap. | **M** |
| 16 | **Review reply drafts** (respond to reviews in admin) | Narrow but proven (`gazi04/ai-review-response`); nice bundle with #6. | **S** |
| 17 | **Agentic Commerce readiness** (structured product feed compatibility w/ Shopware's OpenAI feed channel) | Shopware is standardizing agent-facing feeds in 6.7.9+; FroshAI can offer enrichment (AI-completed attributes/SEO) that improves feed quality rather than competing with it. | **M** |
| 18 | **Usage log → cost estimation & budgets** (per-provider pricing from models.dev, monthly caps) | models.dev catalog already integrated; cost guardrails are the #1 enterprise objection to self-managed AI. | **S** |

---

## Notes & risks

- **Don't chase Copilot feature-for-feature.** Its moat is platform integration + zero setup; FroshAI's moat is openness, CE availability, BYO-key cost control, and the dev-facing `AiClient` facade. Every P0/P1 item above is either unavailable in CE or unavailable anywhere.
- **Experimental label is a chicken-and-egg problem.** Items 1–6 should ship behind existing feature flags so a `0.2.0` can be tagged and published to the Shopware Store / packagist — store presence is itself an adoption driver.
- **Provider effort asymmetry:** Anthropic and streaming are the two real engineering lifts; Mistral and most merchant features are cheap because the abstraction already exists.

### Sources
- FroshAI repo: https://github.com/FriendsOfShopware/FroshAI (codebase reviewed 2026-07-21)
- Shopware AI Copilot feature list: https://docs.shopware.com/en/shopware-6-en/features/shopware-rise/shopware-ai
- Shopware agentic commerce / Copilot agents: https://www.shopware.com/en/press/press-releases/shopware-community-day-2026-shopware-becomes-the-open-commerce-infrastructure-for-the-agentic-era/
- Agentic Commerce feeds (OpenAI product feed, 6.7.9/6.7.10): https://www.shopware.com/en/news/shopware-6-release-news-may-2026/ , https://www.atwix.com/shopware/shopware-6-7-9-0/
- Competing store plugins: store.shopware.com listings (bilob AI Shop-Assistent, bilob ChatGPT Product/Category Description, crays AI texts, PIT Solutions AI Content Generator)
- Community plugins: github.com/borisdeluxe/falara-shopware, github.com/gazi04/ai-review-response, github.com/MichaelBarabanov/AiProductDescription, github.com/astrotmo/AiCommerceAssistant
