<?php

namespace Database\Seeders;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\ClientContact;
use App\Models\Courier;
use App\Models\Delivery;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Product;
use App\Models\SalesTarget;
use App\Models\StockLevel;
use App\Models\StockMovement;
use App\Models\Ticket;
use App\Models\User;
use App\Models\Visit;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            $this->seedCompany();
        });
    }

    private function seedCompany(): void
    {
        $users = $this->seedUsers();
        $warehouses = $this->seedWarehouses();
        $products = $this->seedProducts();
        $couriers = $this->seedCouriers();
        $clients = $this->seedClients($users);

        $this->seedStock($warehouses, $products, $users);
        $orders = $this->seedOrders($clients, $users, $warehouses, $products, $couriers);

        $this->seedVisits($clients, $users, $products);
        $this->seedTickets($clients, $users, $orders);
        $this->seedTargets($users);
    }

    private function seedUsers(): array
    {
        $rows = [
            'owner' => ['Thandi Mokoena', 'owner@egoli.test', User::ROLE_OWNER, '+27 82 441 9081', 'ED-001'],
            'management' => ['Sipho Ndlovu', 'management@egoli.test', User::ROLE_MANAGEMENT, '+27 83 552 7710', 'ED-002'],
            'rep_internal' => ['Lerato Khumalo', 'sales@egoli.test', User::ROLE_INTERNAL_SALES, '+27 84 220 6642', 'ED-010'],
            'rep_dist' => ['Themba Dlamini', 'rep@egoli.test', User::ROLE_DISTRIBUTION_SALES, '+27 72 918 4433', 'ED-011'],
            'rep_dist2' => ['Naledi Mahlangu', 'rep2@egoli.test', User::ROLE_DISTRIBUTION_SALES, '+27 76 331 2088', 'ED-012'],
            'finance' => ['Riaan van Wyk', 'finance@egoli.test', User::ROLE_FINANCE, '+27 82 115 7794', 'ED-020'],
            'warehouse' => ['Pieter Botha', 'warehouse@egoli.test', User::ROLE_WAREHOUSE, '+27 71 664 0092', 'ED-030'],
            'production' => ['Zanele Mthembu', 'production@egoli.test', User::ROLE_PRODUCTION, '+27 79 887 5511', 'ED-040'],
        ];

        $users = [];

        foreach ($rows as $key => [$name, $email, $role, $phone, $code]) {
            $user = User::updateOrCreate(
                ['email' => $email],
                [
                    'name' => $name,
                    'role' => $role,
                    'phone' => $phone,
                    'employee_code' => $code,
                    'is_active' => true,
                    'password' => 'password',
                    'email_verified_at' => now(),
                ],
            );

            $users[$key] = $user;
        }

        return $users;
    }

    private function seedWarehouses(): array
    {
        $rows = [
            'JHB' => ['Johannesburg Main', '14 Distillery Road, Germiston', 'Johannesburg', '+27 11 555 0184'],
            'CPT' => ['Cape Town Depot', '8 Marine Drive, Paarden Eiland', 'Cape Town', '+27 21 555 0121'],
            'DBN' => ['Durban Hub', '31 Umgeni Road, Durban Central', 'Durban', '+27 31 555 0177'],
        ];

        $warehouses = [];

        foreach ($rows as $code => [$name, $address, $city, $phone]) {
            $warehouses[$code] = Warehouse::updateOrCreate(
                ['code' => $code],
                ['name' => $name, 'address' => $address, 'city' => $city, 'phone' => $phone, 'is_active' => true],
            );
        }

        return $warehouses;
    }

    private function seedProducts(): array
    {
        $rows = [
            'gin750' => ['EG-GIN-750', 'Egoli Dry Gin 750ml', 'Gin', 'bottle', 185.00, 329.00, 24],
            'gin500' => ['EG-GIN-500', 'Egoli Dry Gin 500ml', 'Gin', 'bottle', 132.00, 239.00, 20],
            'pink750' => ['EG-PINK-750', 'Egoli Pink Gin 750ml', 'Gin', 'bottle', 192.00, 349.00, 18],
            'vodka750' => ['EG-VOD-750', 'Egoli Pure Vodka 750ml', 'Vodka', 'bottle', 168.00, 299.00, 24],
            'vodka1l' => ['EG-VOD-1L', 'Egoli Pure Vodka 1L', 'Vodka', 'bottle', 255.00, 449.00, 12],
            'rum750' => ['EG-RUM-750', 'Egoli Spiced Rum 750ml', 'Rum', 'bottle', 205.00, 379.00, 18],
            'whisky750' => ['EG-WHK-750', 'Egoli Single Malt 750ml', 'Whisky', 'bottle', 560.00, 899.00, 10],
            'whisky500' => ['EG-WHK-500', 'Egoli Single Malt 500ml', 'Whisky', 'bottle', 395.00, 649.00, 10],
            'coffee750' => ['EG-LIQ-750', 'Egoli Coffee Liqueur 750ml', 'Liqueur', 'bottle', 148.00, 269.00, 16],
            'brandy750' => ['EG-AG-750', 'Egoli Amber Gold Brandy 750ml', 'Brandy', 'bottle', 225.00, 449.00, 20],
            'ginmini' => ['EG-GIN-MINI', 'Egoli Gin Miniature 50ml', 'Gin', 'unit', 18.00, 49.00, 40],
            'tonic200' => ['EG-TONIC-200', 'Egoli Indian Tonic 200ml', 'Mixer', 'bottle', 9.50, 22.00, 60],
            'glasspack' => ['EG-GLASS-2', 'Egoli Gin Glass Twin Pack', 'Merchandise', 'pack', 68.00, 149.00, 15],
            'giftbox' => ['EG-GIFT-1', 'Egoli Discovery Gift Box', 'Gifting', 'box', 410.00, 699.00, 10],
        ];

        $products = [];

        foreach ($rows as $key => [$sku, $name, $category, $unit, $cost, $sell, $reorder]) {
            $products[$key] = Product::updateOrCreate(
                ['sku' => $sku],
                [
                    'name' => $name,
                    'category' => $category,
                    'unit' => $unit,
                    'cost_price' => $cost,
                    'sell_price' => $sell,
                    'reorder_level' => $reorder,
                    'description' => "{$name} from the Egoli Distil range.",
                    'is_active' => true,
                ],
            );
        }

        return $products;
    }

    private function seedCouriers(): array
    {
        $rows = [
            'fast' => ['Fastway Couriers', '+27 86 100 2030', '1.5 ton panel van'],
            'gauteng' => ['Gauteng Logistics', '+27 82 443 7712', '4 ton truck'],
            'cape' => ['Cape Route Deliveries', '+27 83 220 6650', '1 ton bakkie'],
            'durban' => ['Durban Metro Freight', '+27 31 555 0199', '3 ton truck'],
        ];

        $couriers = [];

        foreach ($rows as $key => [$name, $phone, $vehicle]) {
            $couriers[$key] = Courier::updateOrCreate(
                ['name' => $name],
                ['phone' => $phone, 'vehicle' => $vehicle, 'is_active' => true],
            );
        }

        return $couriers;
    }

    private function seedClients(array $users): array
    {
        $rows = [
            ['The Bottle Store Rosebank', 'retail', 'JHB', 'Sipho Maseko', 'orders@bottlestorerosebank.test', '011 447 0021', '12 Oxford Road, Rosebank', 'Johannesburg', 'Gauteng', 25000, 30, 'rep_internal'],
            ['Sandton Wine & Spirits', 'retail', 'JHB', 'Anele Dube', 'buyer@sandtonwine.test', '011 883 7741', '5 Rivonia Road, Sandton', 'Johannesburg', 'Gauteng', 40000, 30, 'rep_internal'],
            ['Melville Corner Bar', 'on_trade', 'JHB', 'Kabelo Sithole', 'kabelo@melvillecorner.test', '011 726 5530', '7 7th Street, Melville', 'Johannesburg', 'Gauteng', 15000, 14, 'rep_dist'],
            ['Braamfontein Craft House', 'on_trade', 'JHB', 'Nomsa Mahlaba', 'bar@braamcrafthouse.test', '011 339 8822', '44 Juta Street, Braamfontein', 'Johannesburg', 'Gauteng', 20000, 30, 'rep_dist'],
            ['Fourways Fine Liquor', 'retail', 'JHB', 'Johan du Plessis', 'johan@fourwaysliquor.test', '011 465 1073', 'Shop 8, Fourways Mall', 'Johannesburg', 'Gauteng', 35000, 30, 'rep_dist2'],
            ['Pretoria Gin Room', 'on_trade', 'JHB', 'Refilwe Modise', 'hello@pretoriaginroom.test', '012 362 4488', '19 Hazelwood Road', 'Pretoria', 'Gauteng', 18000, 14, 'rep_internal'],
            ['Cape Quarter Cellars', 'retail', 'CPT', 'Megan Adams', 'orders@capequartercellars.test', '021 421 7788', '27 Somerset Road, De Waterkant', 'Cape Town', 'Western Cape', 30000, 30, 'rep_dist'],
            ['V&A Waterfront Hotel', 'hotel', 'CPT', 'Liam Petersen', 'procurement@vahotel.test', '021 555 1100', '1 Dock Road, V&A Waterfront', 'Cape Town', 'Western Cape', 80000, 45, 'rep_dist2'],
            ['Camps Bay Sundowner Bar', 'on_trade', 'CPT', 'Zoë Fourie', 'bar@campsbaysundowner.test', '021 438 9021', '33 Victoria Road, Camps Bay', 'Cape Town', 'Western Cape', 22000, 14, 'rep_dist'],
            ['Stellenbosch Wine Co', 'distributor', 'CPT', 'Pieter de Wet', 'trade@stellenboschwine.test', '021 883 3122', '8 Dorp Street', 'Stellenbosch', 'Western Cape', 120000, 30, 'rep_dist2'],
            ['Durban North Bottle Store', 'retail', 'DBN', 'Sanele Mkhize', 'buy@durbannorthbottle.test', '031 563 7712', '15 Umhlanga Rocks Drive', 'Durban', 'KwaZulu-Natal', 28000, 30, 'rep_dist'],
            ['Umhlanga Beach Club', 'on_trade', 'DBN', 'Kirsten Naidoo', 'events@umhlangabeachclub.test', '031 561 4410', '2 Lagoon Drive, Umhlanga', 'Durban', 'KwaZulu-Natal', 26000, 30, 'rep_dist2'],
            ['Gateway Hotel & Spa', 'hotel', 'DBN', 'Bongani Zulu', 'fnb@gatewayhotel.test', '031 566 2200', '1 Palm Boulevard, Umhlanga', 'Durban', 'KwaZulu-Natal', 60000, 45, 'rep_dist'],
            ['Soweto Corner Tavern', 'on_trade', 'JHB', 'Mandla Motaung', 'mandla@sowetotavern.test', '011 982 3341', '2102 Vilakazi Street, Orlando West', 'Soweto', 'Gauteng', 10000, 7, 'rep_internal'],
            ['Centurion Liquor Hub', 'wholesale', 'JHB', 'Elsa Grobler', 'orders@centurionliquor.test', '012 660 2211', '72 Old Johannesburg Road', 'Centurion', 'Gauteng', 75000, 30, 'rep_internal'],
            ['Atlantic Seaboard Distributors', 'distributor', 'CPT', 'Ryan Daniels', 'supply@atlanticseaboard.test', '021 433 8890', '9 Beach Road, Mouille Point', 'Cape Town', 'Western Cape', 100000, 30, 'rep_dist2'],
            ['KZN Coastal Traders', 'distributor', 'DBN', 'Dineo Khumalo', 'trade@kzncoastal.test', '031 304 8811', '101 Margaret Mncadi Avenue', 'Durban', 'KwaZulu-Natal', 90000, 30, 'rep_dist'],
            ['Rosebank Rooftop Restaurant', 'on_trade', 'JHB', 'Tumelo Mabaso', 'bar@rosebankrooftop.test', '011 268 4400', '20 Bath Avenue, Rosebank', 'Johannesburg', 'Gauteng', 30000, 30, 'rep_dist2'],
        ];

        $clients = [];

        foreach ($rows as $index => [$name, $type, $wh, $contact, $email, $phone, $address, $city, $province, $limit, $terms, $rep]) {
            $client = Client::updateOrCreate(
                ['name' => $name],
                [
                    'code' => 'CLI-'.str_pad((string) ($index + 1), 4, '0', STR_PAD_LEFT),
                    'type' => $type,
                    'contact_name' => $contact,
                    'email' => $email,
                    'phone' => $phone,
                    'address' => $address,
                    'city' => $city,
                    'province' => $province,
                    'credit_limit' => $limit,
                    'payment_terms_days' => $terms,
                    'assigned_rep_id' => $users[$rep]->id,
                    'notes' => null,
                    'is_active' => true,
                    'created_at' => now()->subMonths(random_int(2, 10)),
                ],
            );

            if ($client->contacts()->count() === 0) {
                ClientContact::create([
                    'client_id' => $client->id,
                    'name' => $contact,
                    'position' => 'Owner / buyer',
                    'email' => $email,
                    'phone' => $phone,
                    'is_primary' => true,
                ]);
            }

            $clients[] = $client;
        }

        return $clients;
    }

    private function seedStock(array $warehouses, array $products, array $users): void
    {
        $base = [
            'JHB' => 400,
            'CPT' => 220,
            'DBN' => 160,
        ];

        $overrides = [
            'ginmini' => ['JHB' => 26, 'CPT' => 9, 'DBN' => 6],
            'glasspack' => ['JHB' => 32, 'CPT' => 13, 'DBN' => 8],
            'giftbox' => ['JHB' => 18, 'CPT' => 7, 'DBN' => 5],
            'whisky750' => ['JHB' => 80, 'CPT' => 42, 'DBN' => 30],
        ];

        $receivedAt = now()->subMonths(3);

        foreach ($warehouses as $code => $warehouse) {
            foreach ($products as $key => $product) {
                $quantity = $overrides[$key][$code] ?? $base[$code];

                StockLevel::updateOrCreate(
                    ['warehouse_id' => $warehouse->id, 'product_id' => $product->id],
                    ['quantity' => 0, 'reserved_quantity' => 0],
                );

                $this->applyMovement($warehouse, $product, $users['warehouse']->id, 'receipt', $quantity, 0, null, 'Opening stock receipt', $receivedAt);
            }
        }
    }

    private function seedOrders(array $clients, array $users, array $warehouses, array $products, array $couriers): array
    {
        $specs = [
            ['client' => 0, 'rep' => 'rep_internal', 'wh' => 'JHB', 'status' => Order::DELIVERED, 'days' => 2, 'items' => [['gin750', 6, 0], ['vodka750', 4, 0], ['tonic200', 12, 0]]],
            ['client' => 2, 'rep' => 'rep_dist', 'wh' => 'JHB', 'status' => Order::DELIVERED, 'days' => 5, 'items' => [['pink750', 4, 5], ['gin500', 6, 0], ['glasspack', 2, 0]]],
            ['client' => 6, 'rep' => 'rep_dist', 'wh' => 'CPT', 'status' => Order::DELIVERED, 'days' => 8, 'items' => [['gin750', 8, 0], ['coffee750', 3, 0]]],
            ['client' => 10, 'rep' => 'rep_dist', 'wh' => 'DBN', 'status' => Order::DELIVERED, 'days' => 12, 'items' => [['brandy750', 6, 3], ['rum750', 4, 0]]],
            ['client' => 1, 'rep' => 'rep_internal', 'wh' => 'JHB', 'status' => Order::DELIVERED, 'days' => 18, 'items' => [['whisky750', 3, 0], ['vodka1l', 2, 0], ['giftbox', 2, 0]]],
            ['client' => 7, 'rep' => 'rep_dist2', 'wh' => 'CPT', 'status' => Order::DELIVERED, 'days' => 24, 'items' => [['gin750', 10, 7], ['vodka750', 8, 0], ['tonic200', 24, 0]], 'payment' => 'partial'],
            ['client' => 11, 'rep' => 'rep_dist2', 'wh' => 'DBN', 'status' => Order::DELIVERED, 'days' => 32, 'items' => [['pink750', 5, 0], ['gin500', 5, 0]]],
            ['client' => 3, 'rep' => 'rep_dist', 'wh' => 'JHB', 'status' => Order::DELIVERED, 'days' => 40, 'items' => [['rum750', 4, 0], ['brandy750', 4, 0]], 'payment' => 'unpaid'],
            ['client' => 12, 'rep' => 'rep_dist', 'wh' => 'DBN', 'status' => Order::DELIVERED, 'days' => 52, 'items' => [['whisky500', 6, 5], ['coffee750', 4, 0]], 'payment' => 'partial'],
            ['client' => 8, 'rep' => 'rep_dist', 'wh' => 'CPT', 'status' => Order::DELIVERED, 'days' => 64, 'items' => [['gin750', 12, 8], ['vodka1l', 6, 0]]],
            ['client' => 4, 'rep' => 'rep_dist2', 'wh' => 'JHB', 'status' => Order::DISPATCHED, 'days' => 1, 'items' => [['gin750', 8, 0], ['tonic200', 12, 0]]],
            ['client' => 13, 'rep' => 'rep_internal', 'wh' => 'JHB', 'status' => Order::DISPATCHED, 'days' => 3, 'items' => [['vodka750', 6, 2], ['rum750', 3, 0]]],
            ['client' => 9, 'rep' => 'rep_dist2', 'wh' => 'CPT', 'status' => Order::DISPATCHED, 'days' => 20, 'items' => [['brandy750', 10, 0]], 'payment' => 'unpaid'],
            ['client' => 14, 'rep' => 'rep_internal', 'wh' => 'JHB', 'status' => Order::PACKED, 'days' => 1, 'items' => [['gin500', 6, 0], ['vodka750', 4, 0]]],
            ['client' => 5, 'rep' => 'rep_internal', 'wh' => 'JHB', 'status' => Order::PACKED, 'days' => 2, 'items' => [['whisky750', 2, 0], ['gin750', 4, 0]]],
            ['client' => 15, 'rep' => 'rep_dist2', 'wh' => 'CPT', 'status' => Order::PICKING, 'days' => 1, 'items' => [['gin750', 15, 5], ['vodka750', 10, 0]]],
            ['client' => 16, 'rep' => 'rep_dist', 'wh' => 'DBN', 'status' => Order::PICKING, 'days' => 4, 'items' => [['brandy750', 8, 0], ['rum750', 6, 0]]],
            ['client' => 17, 'rep' => 'rep_dist2', 'wh' => 'JHB', 'status' => Order::APPROVED, 'days' => 0, 'items' => [['gin750', 4, 0], ['pink750', 2, 0]]],
            ['client' => 0, 'rep' => 'rep_internal', 'wh' => 'JHB', 'status' => Order::APPROVED, 'days' => 0, 'items' => [['gin500', 3, 0], ['coffee750', 2, 0]]],
            ['client' => 15, 'rep' => 'rep_dist', 'wh' => 'CPT', 'status' => Order::INVOICED, 'days' => 0, 'items' => [['rum750', 5, 0], ['brandy750', 5, 0]]],
            ['client' => 1, 'rep' => 'rep_internal', 'wh' => 'JHB', 'status' => Order::PENDING_APPROVAL, 'days' => 0, 'items' => [['whisky750', 30, 0], ['gin750', 50, 0], ['vodka1l', 20, 0]], 'exception' => 'Order total exceeds the R50 000 auto-approval limit.'],
            ['client' => 2, 'rep' => 'rep_dist', 'wh' => 'JHB', 'status' => Order::PENDING_APPROVAL, 'days' => 0, 'items' => [['gin750', 5, 15]], 'exception' => 'A line discount exceeds 10%.'],
            ['client' => 3, 'rep' => 'rep_dist', 'wh' => 'JHB', 'status' => Order::PENDING_APPROVAL, 'days' => 1, 'items' => [['brandy750', 20, 0], ['whisky750', 15, 0]], 'exception' => 'The order exceeds the client credit limit.'],
            ['client' => 4, 'rep' => 'rep_dist2', 'wh' => 'JHB', 'status' => Order::REJECTED, 'days' => 9, 'items' => [['gin750', 4, 25]], 'exception' => 'A line discount exceeds 10%.', 'approval_notes' => 'Discount not authorised for this account.'],
            ['client' => 6, 'rep' => 'rep_dist', 'wh' => 'CPT', 'status' => Order::CANCELLED, 'days' => 11, 'items' => [['pink750', 3, 0]], 'approval_notes' => 'Client cancelled the order before dispatch.'],
            ['client' => 5, 'rep' => 'rep_internal', 'wh' => 'JHB', 'status' => Order::DELIVERED, 'days' => 75, 'items' => [['gin750', 5, 0], ['tonic200', 10, 0]]],
            ['client' => 2, 'rep' => 'rep_dist', 'wh' => 'JHB', 'status' => Order::DELIVERED, 'days' => 95, 'items' => [['vodka750', 6, 0], ['coffee750', 3, 0]]],
            ['client' => 10, 'rep' => 'rep_dist', 'wh' => 'DBN', 'status' => Order::DELIVERED, 'days' => 120, 'items' => [['brandy750', 7, 0], ['gin750', 5, 0]], 'payment' => 'unpaid'],
            ['client' => 1, 'rep' => 'rep_internal', 'wh' => 'JHB', 'status' => Order::DELIVERED, 'days' => 150, 'items' => [['pink750', 4, 0], ['gin500', 4, 0]]],
            ['client' => 7, 'rep' => 'rep_dist2', 'wh' => 'CPT', 'status' => Order::DELIVERED, 'days' => 170, 'items' => [['gin750', 9, 4]]],
        ];

        $orders = [];
        $finance = $users['finance'];
        $warehouseUser = $users['warehouse'];
        $management = $users['management'];

        foreach ($specs as $index => $spec) {
            $client = $clients[$spec['client']];
            $rep = $users[$spec['rep']];
            $warehouse = $warehouses[$spec['wh']];
            $placedAt = now()->subDays($spec['days'])->setTime(random_int(8, 16), random_int(0, 59));

            $subtotal = 0.0;
            $discountTotal = 0.0;
            $prepared = [];

            foreach ($spec['items'] as [$productKey, $quantity, $discount]) {
                $product = $products[$productKey];
                $gross = round((float) $product->sell_price * $quantity, 2);
                $lineDiscount = round($gross * ($discount / 100), 2);
                $subtotal += $gross;
                $discountTotal += $lineDiscount;
                $prepared[] = [
                    'product_id' => $product->id,
                    'product_name' => $product->name,
                    'sku' => $product->sku,
                    'quantity' => $quantity,
                    'unit_price' => $product->sell_price,
                    'discount_percent' => $discount,
                    'line_total' => round($gross - $lineDiscount, 2),
                ];
            }

            $tax = round(($subtotal - $discountTotal) * 0.15, 2);
            $total = round($subtotal - $discountTotal + $tax, 2);
            $autoApproved = in_array($spec['status'], [Order::APPROVED, Order::INVOICED, Order::PICKING, Order::PACKED, Order::DISPATCHED, Order::DELIVERED, Order::CANCELLED], true);

            $order = Order::create([
                'client_id' => $client->id,
                'user_id' => $rep->id,
                'warehouse_id' => $warehouse->id,
                'channel' => $rep->isRole(User::ROLE_DISTRIBUTION_SALES) ? 'distribution' : 'internal',
                'status' => $spec['status'],
                'subtotal' => $subtotal,
                'discount_total' => $discountTotal,
                'tax_total' => $tax,
                'total' => $total,
                'notes' => null,
                'exception_reason' => $spec['exception'] ?? null,
                'approval_notes' => $spec['approval_notes'] ?? null,
                'approved_by' => null,
                'approved_at' => $autoApproved ? $placedAt->addHours(2) : null,
                'placed_at' => $placedAt,
                'created_at' => $placedAt,
                'updated_at' => $placedAt,
            ]);

            $order->update(['reference' => 'ORD-'.$placedAt->format('Y').'-'.str_pad((string) $order->id, 5, '0', STR_PAD_LEFT)]);

            foreach ($prepared as $item) {
                $order->items()->create($item);
            }

            $order->unsetRelation('items');
            $order->load('items');

            $dispatchedAt = null;
            $deliveredAt = null;

            if (! in_array($spec['status'], [Order::REJECTED, Order::CANCELLED], true)) {
                foreach ($order->items as $item) {
                    $this->applyMovement($warehouse, Product::find($item->product_id), $rep->id, 'reservation', 0, $item->quantity, $order, "Reserved for {$order->reference}", $placedAt);
                }
            }

            if (in_array($spec['status'], [Order::DISPATCHED, Order::DELIVERED], true)) {
                $dispatchedAt = $placedAt->addDays(2);

                foreach ($order->items as $item) {
                    $product = Product::find($item->product_id);
                    $this->applyMovement($warehouse, $product, $warehouseUser->id, 'sale', -$item->quantity, -$item->quantity, $order, "Dispatched on {$order->reference}", $dispatchedAt);
                }

                $order->update(['dispatched_at' => $dispatchedAt]);
            }

            if ($spec['status'] === Order::DELIVERED) {
                $deliveredAt = $dispatchedAt->addDay();
                $order->update(['delivered_at' => $deliveredAt]);
            }

            if (in_array($spec['status'], [Order::REJECTED, Order::CANCELLED], true)) {
                foreach ($order->items as $item) {
                    $this->applyMovement($warehouse, Product::find($item->product_id), $rep->id, 'reservation', 0, $item->quantity, $order, "Reserved for {$order->reference}", $placedAt);
                    $this->applyMovement($warehouse, Product::find($item->product_id), $management->id, 'release', 0, -$item->quantity, $order, "Reservation released for {$order->reference}", $placedAt->addHours(3));
                }
            }

            $this->seedAuditTrail($order, $users, $placedAt, $dispatchedAt, $deliveredAt, $spec);

            if (in_array($spec['status'], [Order::INVOICED, Order::PICKING, Order::PACKED, Order::DISPATCHED, Order::DELIVERED], true)) {
                $this->seedInvoice($order, $users, $spec, $spec['payment'] ?? 'paid');
            }

            if (in_array($spec['status'], [Order::PACKED, Order::DISPATCHED, Order::DELIVERED], true)) {
                $this->seedDelivery($order, $couriers, $spec, $placedAt, $dispatchedAt, $deliveredAt);
            }

            $orders[] = $order;
        }

        return $orders;
    }

    private function seedInvoice(Order $order, array $users, array $spec, string $paymentPlan): void
    {
        $client = $order->client;
        $issue = $order->placed_at->copy()->addDay();
        $due = $issue->copy()->addDays($client->payment_terms_days);

        $invoice = Invoice::create([
            'order_id' => $order->id,
            'client_id' => $client->id,
            'issued_by' => $users['finance']->id,
            'issue_date' => $issue->toDateString(),
            'due_date' => $due->toDateString(),
            'status' => Invoice::UNPAID,
            'subtotal' => $order->subtotal,
            'discount_total' => $order->discount_total,
            'tax_total' => $order->tax_total,
            'total' => $order->total,
            'amount_paid' => 0,
            'notes' => null,
            'created_at' => $issue,
            'updated_at' => $issue,
        ]);

        $invoice->update(['number' => 'INV-'.$issue->format('Y').'-'.str_pad((string) $invoice->id, 5, '0', STR_PAD_LEFT)]);

        foreach ($order->items as $item) {
            $invoice->items()->create([
                'product_id' => $item->product_id,
                'description' => $item->product_name,
                'quantity' => $item->quantity,
                'unit_price' => $item->unit_price,
                'line_total' => $item->line_total,
                'created_at' => $issue,
                'updated_at' => $issue,
            ]);
        }

        $paid = 0.0;

        if ($paymentPlan === 'paid') {
            $paid = (float) $invoice->total;
        } elseif ($paymentPlan === 'partial') {
            $paid = round((float) $invoice->total * 0.4, 2);
        }

        if ($paid > 0) {
            $paidAt = $issue->copy()->addDays(3);

            if ($paidAt->isFuture()) {
                $paidAt = now()->subHours(2);
            }

            $invoice->payments()->create([
                'user_id' => $users['finance']->id,
                'amount' => $paid,
                'method' => 'eft',
                'reference' => 'BNK-'.random_int(100000, 999999),
                'paid_at' => $paidAt,
                'notes' => null,
                'created_at' => $paidAt,
                'updated_at' => $paidAt,
            ]);
        }

        $invoice->refreshStatus();

        AuditLog::create([
            'user_id' => $users['finance']->id,
            'action' => 'invoice.created',
            'auditable_type' => Invoice::class,
            'auditable_id' => $invoice->id,
            'description' => "Invoice {$invoice->number} generated from {$order->reference}.",
            'meta' => ['total' => (float) $invoice->total],
            'created_at' => $issue,
            'updated_at' => $issue,
        ]);
    }

    private function seedDelivery(Order $order, array $couriers, array $spec, CarbonImmutable $placedAt, ?CarbonImmutable $dispatchedAt, ?CarbonImmutable $deliveredAt): void
    {
        $courier = match ($order->warehouse->code) {
            'CPT' => $couriers['cape'],
            'DBN' => $couriers['durban'],
            default => $couriers['fast'],
        };

        $status = match ($spec['status']) {
            Order::DELIVERED => Delivery::DELIVERED,
            Order::DISPATCHED => Delivery::DISPATCHED,
            default => Delivery::ASSIGNED,
        };

        Delivery::create([
            'order_id' => $order->id,
            'courier_id' => $courier->id,
            'status' => $status,
            'scheduled_date' => ($dispatchedAt ?? $placedAt->copy()->addDay())->toDateString(),
            'dispatched_at' => $spec['status'] === Order::PACKED ? null : $dispatchedAt,
            'delivered_at' => $deliveredAt,
            'received_by' => $spec['status'] === Order::DELIVERED ? 'Store manager' : null,
            'pod_notes' => $spec['status'] === Order::DELIVERED ? 'Received in good order.' : null,
            'tracking_note' => 'WAY-'.random_int(10000, 99999),
        ]);
    }

    private function seedAuditTrail(Order $order, array $users, CarbonImmutable $placedAt, ?CarbonImmutable $dispatchedAt, ?CarbonImmutable $deliveredAt, array $spec): void
    {
        $rep = $order->user;

        AuditLog::create([
            'user_id' => $rep->id,
            'action' => 'order.submitted',
            'auditable_type' => Order::class,
            'auditable_id' => $order->id,
            'description' => "Order {$order->reference} submitted by {$rep->name}.",
            'meta' => ['status' => $order->status],
            'created_at' => $placedAt,
            'updated_at' => $placedAt,
        ]);

        if ($order->status === Order::PENDING_APPROVAL) {
            AuditLog::create([
                'user_id' => $rep->id,
                'action' => 'order.exception',
                'auditable_type' => Order::class,
                'auditable_id' => $order->id,
                'description' => "Order {$order->reference} routed to management approval.",
                'meta' => ['reason' => $order->exception_reason],
                'created_at' => $placedAt->copy()->addMinutes(2),
                'updated_at' => $placedAt->copy()->addMinutes(2),
            ]);
        }

        if ($order->status === Order::REJECTED) {
            AuditLog::create([
                'user_id' => $users['management']->id,
                'action' => 'order.rejected',
                'auditable_type' => Order::class,
                'auditable_id' => $order->id,
                'description' => "Order {$order->reference} rejected: {$order->approval_notes}",
                'meta' => null,
                'created_at' => $placedAt->copy()->addHours(4),
                'updated_at' => $placedAt->copy()->addHours(4),
            ]);
        }

        if ($order->status === Order::CANCELLED) {
            AuditLog::create([
                'user_id' => $rep->id,
                'action' => 'order.cancelled',
                'auditable_type' => Order::class,
                'auditable_id' => $order->id,
                'description' => "Order {$order->reference} cancelled: {$order->approval_notes}",
                'meta' => null,
                'created_at' => $placedAt->copy()->addHours(5),
                'updated_at' => $placedAt->copy()->addHours(5),
            ]);
        }

        if (in_array($order->status, [Order::APPROVED, Order::INVOICED, Order::PICKING, Order::PACKED, Order::DISPATCHED, Order::DELIVERED], true)) {
            AuditLog::create([
                'user_id' => $rep->id,
                'action' => 'order.auto_approved',
                'auditable_type' => Order::class,
                'auditable_id' => $order->id,
                'description' => "Order {$order->reference} auto-approved on submission.",
                'meta' => null,
                'created_at' => $placedAt->copy()->addHours(2),
                'updated_at' => $placedAt->copy()->addHours(2),
            ]);
        }

        if ($dispatchedAt) {
            AuditLog::create([
                'user_id' => $users['warehouse']->id,
                'action' => 'order.dispatched',
                'auditable_type' => Order::class,
                'auditable_id' => $order->id,
                'description' => "Order {$order->reference} dispatched from {$order->warehouse->name}.",
                'meta' => null,
                'created_at' => $dispatchedAt,
                'updated_at' => $dispatchedAt,
            ]);
        }

        if ($deliveredAt) {
            AuditLog::create([
                'user_id' => $users['warehouse']->id,
                'action' => 'order.delivered',
                'auditable_type' => Order::class,
                'auditable_id' => $order->id,
                'description' => "Order {$order->reference} delivered and signed for.",
                'meta' => null,
                'created_at' => $deliveredAt,
                'updated_at' => $deliveredAt,
            ]);
        }
    }

    private function seedVisits(array $clients, array $users, array $products): void
    {
        $visits = [
            ['client' => 0, 'rep' => 'rep_internal', 'days' => 0, 'status' => Visit::PLANNED, 'lat' => -26.1462, 'lng' => 28.0436],
            ['client' => 2, 'rep' => 'rep_dist', 'days' => 0, 'status' => Visit::CHECKED_IN, 'lat' => -26.1752, 'lng' => 28.0043],
            ['client' => 4, 'rep' => 'rep_dist2', 'days' => 0, 'status' => Visit::PLANNED, 'lat' => -26.0172, 'lng' => 28.0117],
            ['client' => 3, 'rep' => 'rep_dist', 'days' => 1, 'status' => Visit::COMPLETED, 'lat' => -26.1929, 'lng' => 28.0305],
            ['client' => 1, 'rep' => 'rep_internal', 'days' => 1, 'status' => Visit::COMPLETED, 'lat' => -26.1076, 'lng' => 28.0567],
            ['client' => 6, 'rep' => 'rep_dist', 'days' => 2, 'status' => Visit::COMPLETED, 'lat' => -33.9162, 'lng' => 18.4201],
            ['client' => 10, 'rep' => 'rep_dist', 'days' => 3, 'status' => Visit::COMPLETED, 'lat' => -29.8425, 'lng' => 31.0355],
            ['client' => 17, 'rep' => 'rep_dist2', 'days' => 4, 'status' => Visit::COMPLETED, 'lat' => -26.1462, 'lng' => 28.0436],
            ['client' => 7, 'rep' => 'rep_dist2', 'days' => 5, 'status' => Visit::COMPLETED, 'lat' => -33.9062, 'lng' => 18.4205],
            ['client' => 5, 'rep' => 'rep_internal', 'days' => 6, 'status' => Visit::COMPLETED, 'lat' => -25.7452, 'lng' => 28.2365],
            ['client' => 8, 'rep' => 'rep_dist', 'days' => 7, 'status' => Visit::COMPLETED, 'lat' => -33.9501, 'lng' => 18.3772],
            ['client' => 11, 'rep' => 'rep_dist2', 'days' => 8, 'status' => Visit::COMPLETED, 'lat' => -29.7265, 'lng' => 31.0853],
            ['client' => 9, 'rep' => 'rep_dist2', 'days' => 2, 'status' => Visit::PLANNED, 'lat' => -33.9321, 'lng' => 18.8602],
            ['client' => 12, 'rep' => 'rep_dist', 'days' => 3, 'status' => Visit::PLANNED, 'lat' => -29.7835, 'lng' => 31.0701],
            ['client' => 13, 'rep' => 'rep_internal', 'days' => 1, 'status' => Visit::PLANNED, 'lat' => -26.2431, 'lng' => 27.9077],
        ];

        foreach ($visits as $index => $spec) {
            $client = $clients[$spec['client']];
            $rep = $users[$spec['rep']];
            $date = now()->subDays($spec['days'])->startOfDay();
            $status = $spec['status'];

            $visit = Visit::create([
                'client_id' => $client->id,
                'user_id' => $rep->id,
                'visit_date' => $date->toDateString(),
                'status' => $status,
                'check_in_at' => $status === Visit::PLANNED ? null : $date->copy()->setTime(9, 20 + ($index % 30)),
                'check_out_at' => $status === Visit::COMPLETED ? $date->copy()->setTime(10, 15) : null,
                'latitude' => $status === Visit::PLANNED ? null : $spec['lat'],
                'longitude' => $status === Visit::PLANNED ? null : $spec['lng'],
                'accuracy' => $status === Visit::PLANNED ? null : random_int(400, 1200) / 100,
                'notes' => $status === Visit::COMPLETED ? 'Discussed the summer range and agreed on a gondola end for the pink gin.' : null,
                'stock_notes' => $status === Visit::COMPLETED ? 'Healthy stock levels; two SKUs below par.' : null,
                'merchandise_notes' => $status === Visit::COMPLETED ? 'Pink gin repositioned at eye level with shelf talkers.' : null,
                'competitor_notes' => $status === Visit::COMPLETED ? 'Competitor running a 10% discount on premium gin.' : null,
                'photos' => null,
                'created_at' => $date,
                'updated_at' => $date,
            ]);

            if ($status === Visit::COMPLETED) {
                foreach ([$products['gin750'], $products['pink750'], $products['coffee750']] as $product) {
                    $visit->scans()->create([
                        'product_id' => $product->id,
                        'product_name' => $product->name,
                        'stock_count' => random_int(2, 18),
                        'notes' => null,
                    ]);
                }

                AuditLog::create([
                    'user_id' => $rep->id,
                    'action' => 'visit.completed',
                    'auditable_type' => Visit::class,
                    'auditable_id' => $visit->id,
                    'description' => "Visit report completed at {$client->name}.",
                    'meta' => null,
                    'created_at' => $visit->check_out_at,
                    'updated_at' => $visit->check_out_at,
                ]);
            }

            if ($status === Visit::CHECKED_IN) {
                AuditLog::create([
                    'user_id' => $rep->id,
                    'action' => 'visit.checked_in',
                    'auditable_type' => Visit::class,
                    'auditable_id' => $visit->id,
                    'description' => "GPS check-in at {$client->name}.",
                    'meta' => ['latitude' => $spec['lat'], 'longitude' => $spec['lng']],
                    'created_at' => $visit->check_in_at,
                    'updated_at' => $visit->check_in_at,
                ]);
            }
        }
    }

    private function seedTickets(array $clients, array $users, array $orders): void
    {
        $rows = [
            [0, 0, 'damage', Ticket::OPEN, 'high', 'Broken bottles on delivery', 'Three bottles of Dry Gin arrived cracked in the case. Client has quarantined the stock and sent photos.', 'warehouse'],
            [10, 3, 'return', Ticket::IN_PROGRESS, 'medium', 'Slow-moving stock return', 'Client would like to return six bottles of coffee liqueur in exchange for gin.', 'warehouse'],
            [3, 7, 'complaint', Ticket::OPEN, 'medium', 'Late delivery complaint', 'Order arrived a day after the agreed delivery window, client is requesting a delivery credit.', null],
            [7, 5, 'dispute', Ticket::RESOLVED, 'medium', 'Invoice quantity dispute', 'Client disputed one line on the invoice. Delivery note confirms the correct quantity.', 'finance'],
            [12, 8, 'complaint', Ticket::CLOSED, 'low', 'Missing shelf talkers', 'Merchandising pack did not include the new shelf talkers. Replacements delivered.', 'management'],
            [5, null, 'damage', Ticket::OPEN, 'high', 'Damaged gift boxes', 'Two gift boxes were crushed in transit and cannot be sold.', 'warehouse'],
        ];

        foreach ($rows as $index => [$clientIndex, $orderIndex, $type, $status, $priority, $subject, $description, $assignee]) {
            $creator = $users['rep_dist'];

            $ticket = Ticket::create([
                'client_id' => $clients[$clientIndex]->id,
                'order_id' => $orderIndex === null ? null : $orders[$orderIndex]->id,
                'created_by' => $creator->id,
                'assigned_to' => $assignee ? $users[$assignee]->id : null,
                'type' => $type,
                'status' => $status,
                'priority' => $priority,
                'subject' => $subject,
                'description' => $description,
                'resolution' => in_array($status, [Ticket::RESOLVED, Ticket::CLOSED], true) ? 'Investigated, agreed with the client and resolved.' : null,
                'resolved_at' => in_array($status, [Ticket::RESOLVED, Ticket::CLOSED], true) ? now()->subDays(2) : null,
                'created_at' => now()->subDays(6 - $index),
            ]);

            $ticket->update(['reference' => 'TKT-'.now()->format('Y').'-'.str_pad((string) $ticket->id, 4, '0', STR_PAD_LEFT)]);
        }
    }

    private function seedTargets(array $users): void
    {
        $targets = [
            'rep_internal' => 300000,
            'rep_dist' => 350000,
            'rep_dist2' => 280000,
        ];

        foreach ([0, 1, 2] as $monthsAgo) {
            $period = now()->subMonthsNoOverflow($monthsAgo)->format('Y-m');

            foreach ($targets as $rep => $amount) {
                SalesTarget::updateOrCreate(
                    ['user_id' => $users[$rep]->id, 'period' => $period],
                    [
                        'target_amount' => $monthsAgo === 0 ? $amount : (int) ($amount * (0.85 + (0.05 * $monthsAgo))),
                        'notes' => $monthsAgo === 0 ? 'Current monthly target' : null,
                    ],
                );
            }
        }
    }

    private function applyMovement(
        Warehouse $warehouse,
        Product $product,
        ?int $userId,
        string $type,
        int $quantityChange,
        int $reservedChange,
        ?Model $reference,
        ?string $notes,
        CarbonImmutable $at,
    ): void {
        $level = StockLevel::firstOrCreate(
            ['warehouse_id' => $warehouse->id, 'product_id' => $product->id],
            ['quantity' => 0, 'reserved_quantity' => 0],
        );

        $level->quantity += $quantityChange;
        $level->reserved_quantity += $reservedChange;
        $level->save();

        StockMovement::create([
            'warehouse_id' => $warehouse->id,
            'product_id' => $product->id,
            'user_id' => $userId,
            'type' => $type,
            'quantity_change' => $quantityChange,
            'reserved_change' => $reservedChange,
            'reference_type' => $reference ? $reference::class : null,
            'reference_id' => $reference?->getKey(),
            'notes' => $notes,
            'created_at' => $at,
            'updated_at' => $at,
        ]);
    }
}
