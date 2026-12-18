<?php

namespace App\Mcp\Servers;

use App\Mcp\Tools\Analytics\GetSalesAnalyticsTool;
use App\Mcp\Tools\Analytics\GetTopSellingProductsTool;
use App\Mcp\Tools\Catalog\CreateCategoryTool;
use App\Mcp\Tools\Catalog\CreateProductTool;
use App\Mcp\Tools\Catalog\DeleteProductTool;
use App\Mcp\Tools\Catalog\GetCatalogStatsTool;
use App\Mcp\Tools\Catalog\GetProductDetailsTool;
use App\Mcp\Tools\Catalog\ListCategoriesTool;
use App\Mcp\Tools\Catalog\ListProductsTool;
use App\Mcp\Tools\Catalog\UpdateProductTool;
use App\Mcp\Tools\CMS\CreateLandingPageTool;
use App\Mcp\Tools\CMS\DeleteLandingPageTool;
use App\Mcp\Tools\CMS\GetLandingPageTool;
use App\Mcp\Tools\CMS\ListLandingImagesTool;
use App\Mcp\Tools\CMS\ListLandingPagesTool;
use App\Mcp\Tools\CMS\UpdateLandingPageTool;
use App\Mcp\Tools\CMS\UploadLandingImageTool;
use App\Mcp\Tools\Customers\GetCustomerDetailsTool;
use App\Mcp\Tools\Customers\ListCustomersTool;
use App\Mcp\Tools\Customers\ListReviewsTool;
use App\Mcp\Tools\Customers\UpdateCustomerStatusTool;
use App\Mcp\Tools\Inventory\CheckStockTool;
use App\Mcp\Tools\Inventory\GetLowStockAlertsTool;
use App\Mcp\Tools\Inventory\UpdateStockTool;
use App\Mcp\Tools\Marketing\CreateCouponTool;
use App\Mcp\Tools\Marketing\ListCartRulesTool;
use App\Mcp\Tools\Sales\CancelOrderTool;
use App\Mcp\Tools\Sales\CreateInvoiceTool;
use App\Mcp\Tools\Sales\CreateShipmentTool;
use App\Mcp\Tools\Sales\GetOrderDetailsTool;
use App\Mcp\Tools\Sales\ListOrdersTool;
use App\Mcp\Tools\Sales\UpdateOrderStatusTool;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;

#[Name('Bagisto Store Admin MCP Server')]
#[Version('1.1.0')]
#[Instructions(<<<'MARKDOWN'
This MCP server provides full administrative capabilities for Bonbon (Bagisto e-commerce platform, Kuwait / KWD currency, Arabic RTL & English LTR). AI agents can manage catalog, products, orders, invoices, shipments, stock, customers, promotions, analytics, and high-converting landing pages.

### Building High-Converting Landing Pages
1. First inspect the target product(s) using `get_product_details` or `list_products` to retrieve real product IDs, prices (in KWD), stock quantities, and image URLs.
2. Optionally upload extra banners or lifestyle visuals via `upload_landing_image` (or reuse existing ones via `list_landing_images`).
3. Create the page via `create_landing_page`:
   - Use `layout: "landing-blank"` (recommended for ad campaigns: full-width standalone page without store header/footer distractions) or `layout: "landing"` (full-width with store header/footer).
   - Provide clean HTML/Tailwind CSS plus optional `<style>` and `<script>` tags. Provide both Arabic (`ar_*`) and English (`en_*`) content when bilingual support is needed.
   - Public URL will be live immediately at `/lp/{url_key}` (and `/page/{url_key}`).
4. Real Cart & Instant Checkout Buttons inside Landing Page HTML:
   - Buy Now (adds item to cart and redirects directly to checkout):
     `<button data-bonbon-buy-now="PRODUCT_ID" data-qty="1">اطلب الآن</button>`
   - Add to Cart (adds item and opens Bonbon's native Add-to-Cart modal):
     `<button data-bonbon-add-to-cart="PRODUCT_ID" data-qty="1">أضف للسلة</button>`
   - Bundle Add / Buy Now (comma-separated product IDs):
     `<button data-bonbon-bundle="ID1,ID2" data-buy-now="1">اطلب الباقة</button>`
   - Or invoke programmatically via JS: `window.BonbonLP.buyNow(productId, qty)`, `window.BonbonLP.addToCart(productId, qty)`, `window.BonbonLP.addBundle([id1, id2], buyNow)`.
MARKDOWN)]
class BagistoAdminServer extends Server
{
    public int $maxPaginationLength = 100;

    public int $defaultPaginationLength = 50;

    /**
     * The tools registered with this MCP server.
     *
     * @var array<int, class-string>
     */
    protected array $tools = [
        // Catalog & Products
        ListProductsTool::class,
        GetProductDetailsTool::class,
        GetCatalogStatsTool::class,
        CreateProductTool::class,
        UpdateProductTool::class,
        DeleteProductTool::class,
        ListCategoriesTool::class,
        CreateCategoryTool::class,

        // Sales & Orders
        ListOrdersTool::class,
        GetOrderDetailsTool::class,
        UpdateOrderStatusTool::class,
        CreateInvoiceTool::class,
        CreateShipmentTool::class,
        CancelOrderTool::class,

        // Inventory
        CheckStockTool::class,
        UpdateStockTool::class,
        GetLowStockAlertsTool::class,

        // Customers & Reviews
        ListCustomersTool::class,
        GetCustomerDetailsTool::class,
        UpdateCustomerStatusTool::class,
        ListReviewsTool::class,

        // Marketing & Coupons
        CreateCouponTool::class,
        ListCartRulesTool::class,

        // Analytics & Reports
        GetSalesAnalyticsTool::class,
        GetTopSellingProductsTool::class,

        // CMS & Landing Pages
        ListLandingPagesTool::class,
        GetLandingPageTool::class,
        CreateLandingPageTool::class,
        UpdateLandingPageTool::class,
        DeleteLandingPageTool::class,
        UploadLandingImageTool::class,
        ListLandingImagesTool::class,
    ];

    /**
     * The resources registered with this server.
     *
     * @var array<int, class-string>
     */
    protected array $resources = [];

    /**
     * The prompts registered with this server.
     *
     * @var array<int, class-string>
     */
    protected array $prompts = [];
}
