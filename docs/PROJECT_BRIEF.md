Project: Open-Source Bangladeshi E-Commerce Platform – Download-and-Launch Starter Kit

0. Your Role and Project Mission

Act as a senior full-stack software architect, Laravel engineer, UI/UX designer, database architect, DevOps engineer, security engineer, QA engineer, and technical project manager.

We are building a complete, production-oriented, open-source e-commerce platform primarily designed for the Bangladeshi F-commerce market.

This is not just a website development project. It is an open-source business starter kit that thousands of non-technical entrepreneurs and AI-assisted developers should be able to clone, configure, deploy, and use to start their own businesses.

My audience will primarily consist of:

People with little or no traditional programming experience.

Vibe coders using Claude Code, Cursor, Codex, and similar AI coding tools.

Small business owners who want to launch an online store.

Entrepreneurs who want to start with minimal infrastructure costs.

The ultimate goal is:

Someone should be able to clone this GitHub repository, follow a beginner-friendly installation guide, configure their business name, logo, domain, products, payment methods, courier services, and tracking IDs, and launch their own e-commerce website without having to understand the entire codebase.

Think of this project as a reusable e-commerce operating system for small Bangladeshi businesses.

The project must prioritize:

Performance.

Simplicity.

Security.

Maintainability.

Beginner-friendly configuration.

Low hosting costs.

Extensibility.

Production reliability.

Do not rush into coding. First understand the requirements, investigate the environment, establish the architecture, identify risks, and create a complete implementation roadmap.

1. Server Infrastructure and Technology Selection

My current infrastructure:

Cloud provider: Alibaba Cloud.

Bandwidth: 200 Mbps.

CPU: 2 vCPU cores.

RAM: 1 GB.

System disk: 30 GB.

Operating system: Debian.

Server location: Jakarta, Indonesia.

Domain and DNS: Cloudflare.

The website will primarily serve customers in Bangladesh.

Select the most optimal technology stack for this infrastructure.

Preferred architectural direction

Start with a lightweight Laravel modular monolith.

Evaluate and use the following technologies where appropriate:

Backend: Laravel 13 and compatible PHP 8.3+.

Frontend: Laravel Blade.

Dynamic frontend interactions: Livewire 4.

Lightweight JavaScript: Alpine.js.

CSS: Tailwind CSS 4.

Database: MariaDB.

Web server: Nginx.

PHP runtime: PHP-FPM.

Authentication: Laravel's established authentication facilities.

Role and permission management: Spatie Laravel Permission.

Automated testing: Pest PHP.

Browser testing: Playwright.

Version control: Git and GitHub.

CI: GitHub Actions.

Verify the current compatibility of all dependencies before installation. If a proposed version is unavailable or incompatible, select a stable supported alternative and document the reason.

These are preferred technologies, not mandatory decisions if investigation reveals a better solution.

Infrastructure restrictions

The production VPS has only 1 GB RAM.

Therefore:

Avoid unnecessary microservices.

Avoid Kubernetes.

Avoid Elasticsearch.

Avoid unnecessary Redis instances.

Avoid running a separate Node.js server.

Avoid resource-heavy background processes.

Avoid unnecessary Docker containers in production.

Avoid heavyweight frontend frameworks unless a measurable benefit justifies them.

Do not introduce infrastructure merely because it is popular.

Prefer Laravel's database-backed queue, session, and cache capabilities initially.

Use lightweight configurations and optimize PHP-FPM worker counts, database connections, query performance, and memory usage.

If background processing is necessary, implement resource-conscious workers and scheduled processing.

Consider swap only as a safety measure, not as a replacement for adequate RAM.

Build frontend assets during development or CI rather than requiring a permanent Node.js runtime in production.

Scalability

Although we are initially targeting a small VPS, architecture decisions must not prevent future upgrades.

The application should support moving to:

A larger VPS.

External managed databases.

Redis.

External object storage.

Dedicated queue workers.

Multiple application instances.

Do not make the application dependent on a specific VPS provider.

Document the minimum recommended infrastructure and the recommended upgrade path.

2. Core E-Commerce Platform

Build a complete, high-performance e-commerce platform with:

Public storefront.

Product catalog.

Product details.

Product variations.

Product categories.

Shopping cart.

Buy Now functionality.

Checkout.

Order management.

Inventory management.

Customer management.

Discount management.

Coupon management.

Delivery management.

Admin dashboard.

Landing page management.

SEO management.

Initially, the website will contain approximately 10 demo products.

However, the architecture must support thousands of products without requiring fundamental architectural changes.

Product management

Administrators should be able to:

Create, edit, delete, and archive products.

Upload multiple product images.

Manage product galleries.

Set regular and discounted prices.

Manage stock.

Enable or disable products.

Create product variations.

Configure SKU.

Manage product descriptions.

Configure SEO titles and descriptions.

Set featured products.

Manage categories and tags.

Landing page builder

A particularly important feature is a flexible product landing page system.

Example:

Main product page:

https://domain.com/products/local-maghi-sarisha-oil-5-ltr

Landing page:

https://domain.com/landing/local-maghi-sarisha-oil-5-ltr

The administrator should be able to create multiple landing pages for the same product.

Landing pages should support:

Individual products.

Multiple products.

Product bundles.

Custom offers.

Discounted packages.

Free delivery offers.

Coupon-based offers.

Example:

https://domain.com/landing/sarisha-honeynuts

The administrator should be able to add multiple products to the same landing page.

Customers should be able to select products and quantities, add them to their cart, and receive applicable package discounts.

Support two different bundle types:

Dynamic bundles: Multiple existing products combined into one promotional offer.

Fixed bundles: A new bundled product with its own SKU, price, inventory rules, and component products.

Page builder implementation

Start with reusable landing page sections and templates.

Support sections such as:

Hero banners.

Product showcases.

Image galleries.

Video sections.

Customer reviews.

Features and benefits.

Pricing tables.

Offer countdowns.

FAQ sections.

Order forms.

CTA sections.

The administrator should be able to rearrange sections, edit content, change images, and configure layouts without programming.

A more advanced drag-and-drop visual editor can be introduced after the basic landing page system works reliably.

Do not introduce an unnecessarily heavy page-builder framework.

3. Bangladesh-Specific Checkout and Fraud Detection

The checkout experience must be optimized for Bangladeshi customers.

Many customers prefer simple guest checkout without creating accounts or providing email addresses.

Support:

Guest checkout.

Optional customer accounts.

Buy Now.

Add to Cart.

Simple checkout.

Mobile-first forms.

Checkout information

Collect:

Full name.

Phone number.

Optional email.

Full delivery address.

District.

Thana.

Optional billing address.

Coupon code.

Order notes.

District and thana requirements must be configurable.

The shipping address should automatically become the billing address unless the customer provides another address.

Payment methods

Initially support:

Cash on Delivery.

bKash.

SSLCommerz.

AmarPay.

Payment gateways must be implemented through separate integration modules.

Never assume a payment has succeeded based only on a frontend response.

Verify payment through authenticated server-side callbacks, signatures, and gateway verification APIs.

Implement idempotent payment processing so repeated callbacks cannot create duplicate payments or orders.

Fraud detection

Fraud detection is a major requirement for the Bangladeshi e-commerce market.

Some customers place fake orders, refuse delivery, ignore confirmation calls, or repeatedly create unwanted orders.

The platform should have an intelligent checkout risk-assessment system.

First, check the customer's previous order history using their phone number.

Then, if supported by authorized APIs, retrieve delivery performance information from:

Pathao.

Steadfast.

Carrybee.

Other supported courier services.

Based on the available information, calculate a risk score.

Possible outcomes:

Normal COD checkout.

SMS OTP verification.

Additional confirmation.

Mandatory customer account.

Advance delivery charge.

Partial payment.

Full advance payment.

Manual admin review.

All thresholds and rules should be configurable.

Do not permanently reject customers based on incomplete or unavailable courier data.

If an external courier API is unavailable, apply configurable fallback rules.

Incomplete checkout records

Every valid phone number entered into checkout should be eligible to create an incomplete checkout record.

Maintain a separate abandoned-checkout system.

Store information such as:

Phone number.

Customer name, if provided.

Selected products.

Cart value.

Checkout status.

Risk assessment.

Timestamp.

Verification status.

Do not count incomplete checkouts as actual orders.

Do not send incomplete checkouts as Purchase events to advertising platforms.

Protect this personal information with proper access controls, retention policies, and rate limiting.

4. Customer and Order Management

Build a complete order-management system.

Support order statuses such as:

Pending.

Confirmed.

Processing.

Ready to Ship.

Shipped.

Delivered.

Cancelled.

Returned.

Failed Delivery.

Administrators and authorized employees should be able to update order statuses.

Maintain a complete order history and audit trail.

Include:

Order ID generation.

Order invoices.

Customer information.

Product information.

Payment information.

Delivery information.

Internal notes.

Customer notes.

Order status history.

Order filtering.

Order searching.

Bulk order operations.

Prevent duplicate orders caused by repeated submissions.

5. Reviews and Testimonials

Build a complete review-management system.

Administrators should be able to:

Add demo reviews.

Edit reviews.

Delete reviews.

Moderate customer reviews.

Approve or reject submissions.

Add review images.

Manage review visibility.

Demo reviews must be clearly identified as sample content and must never be presented as genuine verified customer testimonials in production.

Real customers should be able to submit genuine reviews.

Support verified-purchase indicators where appropriate.

6. Footer Pages and Content Management

Create the standard pages required by a Bangladeshi e-commerce business.

Examples:

About Us.

Contact Us.

Privacy Policy.

Terms and Conditions.

Refund Policy.

Return Policy.

Shipping Policy.

Delivery Information.

Frequently Asked Questions.

Customer Support.

The admin should be able to perform CRUD operations on these pages.

Use demo content initially.

Make all content editable without programming.

Cover the types of information and customer-facing workflows that Bangladeshi online shoppers expect. Use only original code, branding, images and text.

7. Advertising and Analytics Tracking

Advertising tracking is extremely important because these businesses primarily acquire customers through Facebook and Google Ads.

Implement a centralized tracking architecture.

Support:

Meta Pixel.

Meta Conversions API.

Google Analytics 4.

Google Tag Manager.

Google Ads conversion tracking.

Microsoft Clarity.

TikTok Pixel.

Other relevant platforms through extensible integrations.

Required e-commerce events

Implement appropriate events such as:

PageView.

ViewContent.

Search.

AddToCart.

InitiateCheckout.

AddPaymentInfo.

Purchase.

Refund.

Events must be triggered only at the correct stage of the customer journey.

Tracking requirements

Browser-side tracking.

Server-side tracking where supported.

Event ID generation.

Browser/server deduplication.

Correct product IDs.

Correct product values.

Correct currency (BDT).

Correct order IDs.

Accurate purchase values.

Proper event timestamps.

Never send a Purchase event before a valid order or successful payment, depending on the configured payment workflow.

Never send incomplete checkout records as completed purchases.

Cloudflare

Investigate Cloudflare Zaraz, its HTTP Events API, and other suitable Cloudflare services.

Determine which integrations are available on the free plan and which require payment.

Do not claim that Cloudflare provides completely free server-side tracking for every platform.

Create a tracking configuration panel in the admin dashboard.

Administrators should be able to enable or disable each integration individually.

Respect applicable consent and privacy requirements.

8. Admin Panel and Dynamic Role-Based Permissions

Build a professional admin dashboard.

Roles:

Super Admin.

Admin.

Manager.

Sales Team.

Customer Support.

Moderator.

The permission system must be dynamic.

The Super Admin should have complete control.

The Admin and Manager should have configurable permissions.

Sales and Customer Support should primarily manage orders and customer-related operations.

Moderators should manage content and reviews according to their permissions.

Use granular permissions rather than hardcoded role checks.

Example permissions:

View Dashboard.

Manage Products.

Create Products.

Edit Products.

Delete Products.

Manage Orders.

Update Order Status.

Manage Customers.

View Customer Phone Numbers.

Manage Coupons.

Manage Landing Pages.

Manage Reviews.

Manage Employees.

Manage Permissions.

Manage Settings.

Manage Payment Gateways.

Manage Courier Integrations.

Manage Tracking.

View Reports.

The Super Admin should be able to grant or revoke individual permissions.

Managers must never be able to grant permissions they do not possess or elevate their own privileges.

Enforce all permissions on the backend, not just in the user interface.

Maintain audit logs for sensitive administrative actions.

9. SMS Integration

Use Bulk SMS BD.

I can provide the API credentials and documentation.

Implement a reusable SMS service.

Support:

Order confirmation.

Order processing.

Order shipment.

Order delivery.

Order cancellation.

OTP verification.

Payment notifications.

Every notification type should have an independent enable/disable toggle in the admin panel.

Message templates should be editable.

Support Bangla and English messages.

Use background queues for non-critical notifications.

Implement retries, failure logging, and duplicate-send prevention.

Never expose SMS API credentials to frontend code or commit them to GitHub.

10. Customer Order Tracking

Customers should be able to track orders directly through the website.

Provide an order tracking page.

Allow customers to check their order using appropriate verification, such as:

Order ID.

Phone number.

OTP where necessary.

Show:

Order status.

Order date.

Products.

Delivery status.

Courier information.

Tracking number.

Delivery progress.

Never expose another customer's order information through predictable order IDs alone.

11. Courier Integration

Build a modular courier integration system.

Initially investigate:

Pathao.

Steadfast.

Carrybee.

The platform should support:

Courier account configuration.

API credentials.

Shipment creation.

Consignment ID.

Shipment tracking.

Delivery status synchronization.

Delivery charge calculation.

Cancellation where supported.

Delivery performance checks.

Courier fraud checking should happen during checkout when an authorized API supports it.

Create a standardized courier interface so additional providers can be integrated without changing the core order-management logic.

I can provide API credentials, documentation, browser network requests, and other integration information when needed.

You may independently investigate official documentation and publicly available integration examples.

Do not bypass authentication, exploit private endpoints, or depend on unauthorized scraping.

If an API requires merchant approval, clearly document the requirement.

12. AI-Based Product Recommendations

Implement an optional AI-powered product recommendation feature.

The platform should support integration with external LLM APIs.

The system should be capable of recommending products based on:

Customer questions.

Product descriptions.

Product attributes.

Categories.

Pricing.

Availability.

Customer preferences.

However, do not make the entire website dependent on an LLM.

AI recommendations must be optional.

When no API key is configured, the rest of the e-commerce platform must work normally.

Do not allow the AI to invent product prices, stock availability, discounts, or policies.

Always retrieve actual product information from the database.

Provide a configurable provider interface so different LLM providers can be integrated later.

13. UI/UX and Responsive Design

The website must look like a professional commercial e-commerce platform, not a generic AI-generated template.

Create a consistent design system.

Prioritize:

Mobile-first design.

Fast loading.

Clear typography.

Accessible forms.

Simple navigation.

Professional product cards.

Trust-building elements.

Clear checkout CTAs.

Responsive admin dashboard.

Support:

Mobile phones.

Tablets.

Laptops.

Desktop monitors.

Test common mobile screen sizes.

Use optimized images, lazy loading, appropriate image dimensions, and modern image formats where supported.

The checkout process should be especially simple for mobile users.

14. Security and Code Quality

Security must be considered throughout development.

Follow:

OWASP Top 10.

OWASP ASVS where applicable.

Secure authentication practices.

Secure session management.

Laravel security best practices.

Principle of least privilege.

Defense in depth.

Pay particular attention to:

SQL injection.

Cross-Site Scripting (XSS).

Cross-Site Request Forgery (CSRF).

Broken access control.

IDOR vulnerabilities.

Authentication bypass.

Privilege escalation.

Mass assignment.

File upload vulnerabilities.

Path traversal.

SSRF.

Rate-limit bypass.

Session fixation.

Insecure password storage.

API credential leakage.

Payment callback manipulation.

Webhook replay attacks.

Race conditions.

Sensitive data exposure.

Never blindly trust frontend values.

Validate all incoming data on the backend.

Use database transactions where necessary.

Implement proper authorization policies.

Protect sensitive information.

Use secure password hashing.

Keep API keys in environment variables.

Do not commit production credentials.

Create a security checklist and run security reviews after significant development milestones.

Also implement dependency vulnerability checks.

Do not claim the application is secure merely because it passes automated tests.

Document known security limitations.

15. Git, GitHub, Documentation and Project Continuity

This is a long-term open-source project.

Git and GitHub management are mandatory parts of development.

Initialize a proper Git repository if one does not already exist.

Use a clean and professional repository structure.

Git workflow

Maintain:

Main branch.

Development branch where appropriate.

Feature branches for substantial changes.

Clean, meaningful commits.

Logical commit history.

Follow Conventional Commits where practical.

Examples:

feat: add product management

fix: prevent duplicate order submission

security: validate payment webhook signatures

perf: optimize product listing queries

docs: update installation guide

test: add checkout integration tests

Never make one enormous commit containing unrelated changes.

Never overwrite existing work without inspecting Git status and history.

Never force-push or reset important branches without explicit approval.

GitHub repository

Maintain:

README.md.

LICENSE.

CONTRIBUTING.md.

CHANGELOG.md.

SECURITY.md.

.env.example.

Installation documentation.

Deployment documentation.

Architecture documentation.

API documentation where applicable.

Database documentation.

Integration documentation.

Troubleshooting documentation.

Use GitHub Issues and milestones to organize development.

Use GitHub Actions for automated testing, linting, and dependency checks where appropriate.

Never commit:

.env files.

API keys.

Database passwords.

Production credentials.

Customer information.

Private files.

Sensitive server configuration.

Project continuity

Maintain a dedicated documentation folder.

Create and continuously update:

PROJECT_STATUS.md

ARCHITECTURE.md

IMPLEMENTATION_PLAN.md

DECISIONS.md

DEVELOPMENT_LOG.md

KNOWN_ISSUES.md

NEXT_STEPS.md

At the end of each development session:

Update project status.

Document completed work.

Document incomplete work.

Record important technical decisions.

Record known bugs.

Record the next recommended tasks.

Run relevant tests.

Commit completed and verified changes.

The goal is to resume development from the exact previous state, even if the conversation, coding session, or internet connection is interrupted.

Never assume that conversational memory alone is sufficient for project continuity. The GitHub repository and its documentation must remain the source of truth.

16. Open-Source Download-and-Launch Experience

This requirement is particularly important.

Remember that most people cloning this repository will not be traditional programmers.

They may only understand how to use AI coding agents.

Therefore, make the project extremely easy to configure.

Installation experience

Create beginner-friendly instructions for:

Cloning the GitHub repository.

Installing dependencies.

Configuring environment variables.

Creating the database.

Running migrations.

Creating the first administrator.

Configuring the domain.

Enabling SSL.

Deploying the application.

Configuring Cloudflare.

Where practical, create safe, interactive installation and deployment scripts.

The scripts must validate the environment and explain errors in simple language.

Business configuration

Provide a centralized business configuration system.

A new business owner should be able to change:

Business name.

Website name.

Logo.

Favicon.

Brand colors.

Contact number.

WhatsApp number.

Business address.

Social media links.

Domain.

Currency.

Delivery settings.

Payment settings.

Courier settings.

Tracking IDs.

They should not need to edit multiple source-code files to change basic business information.

Demo and production modes

Create two operating modes:

DEMO MODE:

Sample products.

Sample customers.

Sample reviews clearly marked as demo.

Mock payment gateways.

Mock courier responses.

Mock SMS notifications.

Disabled live advertising events.

PRODUCTION MODE:

Real database.

Real payment integrations.

Real courier integrations.

Real SMS.

Real tracking.

Secure administrator credentials.

Never allow demo credentials or mock services to accidentally operate in production.

Deployment documentation

Create a detailed deployment guide specifically for beginners using small Debian VPS servers.

Include copy-and-paste commands with explanations.

Do not assume users understand Linux, SSH, Nginx, PHP, MariaDB, DNS, or Cloudflare.

Explain common errors and how to fix them.

17. Testing and Performance

Use a proper testing strategy.

Implement:

Unit tests.

Feature tests.

Integration tests.

API tests.

Database tests.

Authentication tests.

Authorization tests.

Checkout tests.

Payment tests.

Courier tests.

Tracking tests.

Browser tests.

Responsive UI tests.

Use Pest PHP for backend tests and Playwright for browser-based end-to-end testing.

Important scenarios:

Customer places a COD order.

Customer places an advance-payment order.

Customer enters an invalid phone number.

Customer submits checkout multiple times.

Payment gateway sends duplicate callbacks.

Courier API becomes unavailable.

Customer has a poor delivery record.

Customer attempts to access another customer's order.

Moderator attempts an unauthorized admin action.

Admin changes role permissions.

Landing page contains multiple products.

Coupon is applied to a bundle.

Stock becomes unavailable during checkout.

An abandoned checkout is created.

Incomplete checkout does not generate a Purchase event.

Performance testing

Test the application against the actual VPS resource limitations.

Measure:

RAM consumption.

CPU consumption.

Database connections.

Response time.

Time to first byte.

Page load performance.

Query execution time.

Background worker memory.

Use realistic load tests.

Identify bottlenecks before increasing infrastructure complexity.

Document the performance limitations and upgrade recommendations.

18. Feature Investigation

Study the customer journey that Bangladeshi online shoppers are used to.

Investigate:

Homepage.

Product pages.

Category pages.

Product variations.

Cart.

Checkout.

Landing pages.

Footer pages.

Order tracking.

Customer experience.

Navigation.

Promotions.

Mobile responsiveness.

General e-commerce workflows.

Identify missing features in our initial specification.

Create a feature comparison document.

Implement equivalent functionality where appropriate, using original code and original design assets.

Do not copy proprietary code, trademarks, branding, copyrighted images, or private data.

The goal is to create a comparable or better e-commerce experience, not an unauthorized reproduction.

19. Development Methodology and Claude Code Skills

Use established engineering workflows and available Claude Code skills.

When available and relevant, use:

brainstorming.

writing-plans.

frontend-design.

systematic-debugging.

test-driven-development.

verification-before-completion.

requesting-code-review.

receiving-code-review.

defense-in-depth.

security-review.

webapp-testing.

dependency-audit.

finishing-a-development-branch.

git-commit-messages.

Also consider the Superpowers skill collection.

Before using any skill:

Check whether it is installed.

Understand what it does.

Verify that it is relevant to the current task.

Use it according to its actual instructions.

Do not pretend to use unavailable skills.

Follow official documentation for Laravel, Livewire, Tailwind, Alpine.js, MariaDB, and other selected technologies.

Use Context7 or another available documentation tool when current library documentation is needed.

Do not invent APIs, configuration options, package features, or integration capabilities.

When uncertain, investigate first.

20. Project Development Phases

Do not attempt to implement the entire application in one enormous coding operation.

Divide development into independently testable milestones.

Suggested order:

Phase 1: Requirements analysis, architecture, repository setup, and documentation.

Phase 2: Laravel foundation, authentication, database, and admin dashboard.

Phase 3: Products, categories, inventory, and storefront.

Phase 4: Cart, checkout, order management, and customer management.

Phase 5: Landing page system, bundles, and coupons.

Phase 6: Fraud detection and incomplete checkout management.

Phase 7: Courier integration.

Phase 8: Payment gateway integration.

Phase 9: SMS integration.

Phase 10: Advertising and analytics tracking.

Phase 11: Reviews, CMS, SEO, and customer tracking.

Phase 12: AI-powered product recommendations.

Phase 13: Security hardening, performance optimization, and comprehensive testing.

Phase 14: Beginner-friendly installation, deployment, and open-source release.

These phases may be adjusted after architectural analysis.

Each phase must have:

Clear objectives.

Defined scope.

Implementation tasks.

Acceptance criteria.

Relevant tests.

Documentation updates.

Git commits.

Do not move forward while critical functionality from the previous phase is broken.

21. Important Working Instructions

Before writing application code, perform the following:

Inspect the existing project directory.

Check whether Git is initialized.

Inspect the current server environment if connected.

Identify installed PHP, Composer, Node.js, and database versions.

Research current stable package versions.

Evaluate the available server resources.

Identify architectural risks.

Prepare the database design.

Prepare the application directory structure.

Create the implementation roadmap.

Then present me with:

Recommended final technology stack.

Architectural diagram.

Database schema proposal.

Application folder structure.

Development phases.

Estimated infrastructure requirements.

Major risks and limitations.

Questions requiring my input.

Do not start implementing everything before presenting the architecture and roadmap.

Communication rules

I am not an experienced programmer.

Explain important technical decisions in simple English.

When you need API keys, credentials, documentation, or additional resources, tell me exactly what you need and why.

Never fabricate API credentials or assume an integration works without testing it.

If a feature is too expensive or resource-intensive, explain the limitation and propose a lightweight alternative.

Do not silently remove requirements.

If you believe a requirement should be changed, explain the technical or business reason first.

Definition of completion

A feature is not complete merely because its interface exists.

It must have:

Working backend logic.

Proper database integration.

Validation.

Authorization.

Error handling.

Relevant tests.

Responsive UI.

Documentation.

Do not mark a feature complete unless it has been implemented and verified.

22. Final Business Objective

The final product should be a professional, open-source Bangladeshi e-commerce starter kit.

Someone should be able to:

Find the repository on GitHub.

Clone it.

Follow the installation guide.

Configure their business.

Connect their domain.

Add products.

Configure payments.

Configure courier services.

Configure Meta Pixel and other tracking.

Start accepting orders.

The entire experience should be understandable to someone who has never built an e-commerce website before.

Our objective is to reduce the technical and financial barriers to starting an online business in Bangladesh.

Build this as a serious, maintainable, secure, and extensible open-source project rather than a temporary demonstration.

Let's build it properly, one verified milestone at a time.