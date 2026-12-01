<?php

namespace App\Services\System;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Fixed current C1 manifest, no general SQL, order lookup, or repair API. */
final class QasCommerceEvidenceService
{
    private const RUN = 'QA-C1-20261201-6F3A9C';
    private const PRODUCTS = [17 => 'S', 18 => 'P', 19 => 'V'];
    private const VARIANTS = [2 => 'V1', 3 => 'V2'];
    private const CUSTOMERS = ['A' => 'qa-flowra-a@example.invalid', 'B' => 'qa-flowra-b@example.invalid'];
    private const CASES = ['M1' => [17, null], 'M2' => [19, 2], 'M3' => [18, null]];

    public function validTag(string $tag): bool
    {
        return preg_match('/\A'.self::RUN.'-M[123]-[AB]-(?:EN|AR)-[DM]-(?:0[1-9]|1[0-2])\z/', $tag) === 1;
    }

    public function snapshot(string $environment, ?string $tag): array
    {
        abort_unless(DB::connection()->transactionLevel() === 1, 503);
        abort_unless($tag === null || $this->validTag($tag), 422);

        $category = $this->table('categories')->where('id', 13)->first(['id', 'name', 'slug', 'status']);
        abort_unless($category && $category->name === self::RUN && $category->slug === strtolower(self::RUN), 409);
        $products = $this->bounded($this->table('products')->where('category_id', 13),
            ['id', 'sku', 'slug', 'quantity', 'status', 'has_variants', 'base_price', 'sale_price'], 3);
        abort_unless($products->count() === 3, 409);
        foreach ($products as $product) {
            $suffix = self::PRODUCTS[(int) $product->id] ?? null;
            abort_unless($suffix !== null && $product->sku === self::RUN.'-'.$suffix
                && $product->slug === strtolower(self::RUN.'-'.$suffix), 409);
        }
        $variants = $this->bounded($this->table('product_variants')->whereIn('product_id', array_keys(self::PRODUCTS)),
            ['id', 'product_id', 'sku', 'stock', 'status', 'is_default', 'price', 'sale_price'], 2);
        abort_unless($variants->count() === 2, 409);
        foreach ($variants as $variant) {
            $suffix = self::VARIANTS[(int) $variant->id] ?? null;
            abort_unless($suffix !== null && (int) $variant->product_id === 19 && $variant->sku === self::RUN.'-'.$suffix, 409);
        }
        $lots = $this->bounded($this->table('inventory_lots')->whereIn('product_id', array_keys(self::PRODUCTS)),
            ['id', 'product_id', 'product_variant_id', 'initial_quantity', 'quantity_on_hand', 'expiration_date'], 64);
        foreach ($lots as $lot) {
            $this->assertPair((int) $lot->product_id, $this->nullableId($lot->product_variant_id));
        }

        $customerIds = [];
        $customers = [];
        foreach (self::CUSTOMERS as $alias => $email) {
            $customer = $this->bounded($this->table('users')->where('email', $email),
                ['id', 'email', 'role_as', 'email_verified_at'], 1)->first();
            abort_unless($alias !== 'B' || $customer !== null, 409);
            $cart = collect();
            if ($customer !== null) {
                abort_unless($customer->email === $email && (int) $customer->role_as === 0, 409);
                $customerIds[$alias] = (int) $customer->id;
                $cart = $this->bounded($this->table('cart_items')->where('user_id', $customer->id),
                    ['id', 'product_id', 'product_variant_id', 'quantity', 'unit_price'], 16);
                foreach ($cart as $item) {
                    $this->assertPair((int) $item->product_id, $this->nullableId($item->product_variant_id));
                }
            }
            $customers[$alias] = ['present' => $customer !== null,
                'verified' => $customer !== null && $customer->email_verified_at !== null,
                'cart_count' => $cart->count(), 'cart_items' => $cart->map(fn ($row) => $this->item($row, false))->values()->all()];
        }

        // Read by server-owned run marker BEFORE owner or product filters.
        // Malformed tags, duplicate cases and foreign matches fail closed.
        $orders = $this->bounded($this->table('orders')->where('notes', 'like', self::RUN.'%'),
            ['id', 'user_id', 'notes', 'sales_channel', 'status', 'payment_status', 'delivery_status',
                'payment_method', 'delivery_method', 'currency', 'subtotal', 'discount_total', 'shipping_total',
                'tax_total', 'grand_total', 'refund_total'], 12);
        $ids = $orders->pluck('id')->all();
        $items = $ids === [] ? collect() : $this->bounded($this->table('order_items')->whereIn('order_id', $ids),
            ['id', 'order_id', 'product_id', 'product_variant_id', 'quantity', 'unit_price', 'line_total'], 64);
        $seen = [];
        $selected = [];
        foreach ($orders as $order) {
            abort_unless(is_string($order->notes) && $this->validTag($order->notes), 409);
            abort_if(isset($seen[$order->notes]), 409);
            $seen[$order->notes] = true;
            $parts = explode('-', substr($order->notes, strlen(self::RUN) + 1));
            [$productId, $variantId] = self::CASES[$parts[0]];
            abort_unless(isset($customerIds[$parts[1]]) && (int) $order->user_id === $customerIds[$parts[1]]
                && $order->sales_channel === 'storefront' && $order->payment_method === 'cash_on_delivery'
                && $order->delivery_method === 'store_pickup' && $order->currency === 'EGP', 409);
            $linked = $items->where('order_id', $order->id)->values();
            abort_unless($linked->isNotEmpty(), 409);
            foreach ($linked as $item) {
                abort_unless((int) $item->product_id === $productId && $this->nullableId($item->product_variant_id) === $variantId, 409);
            }
            if ($tag !== null && $order->notes === $tag) {
                $selected[] = $this->order($order, $linked, $lots, $productId, $variantId);
            }
        }

        return [
            'status' => 'EVIDENCE_ONLY', 'schema_version' => 1, 'environment' => $environment,
            'captured_at' => now('UTC')->toIso8601String(), 'run' => self::RUN, 'run_order_count' => $orders->count(),
            'category' => ['id' => 13, 'status' => (bool) $category->status],
            'products' => $products->map(fn ($p) => [
                'id' => (int) $p->id, 'quantity' => (int) $p->quantity, 'status' => (bool) $p->status,
                'has_variants' => (bool) $p->has_variants, 'base_price' => $this->money($p->base_price),
                'sale_price' => $p->sale_price === null ? null : $this->money($p->sale_price),
            ])->values()->all(),
            'variants' => $variants->map(fn ($v) => [
                'id' => (int) $v->id, 'product_id' => (int) $v->product_id, 'stock' => (int) $v->stock,
                'status' => (bool) $v->status, 'is_default' => (bool) $v->is_default,
                'price' => $v->price === null ? null : $this->money($v->price),
                'sale_price' => $v->sale_price === null ? null : $this->money($v->sale_price),
            ])->values()->all(),
            'lots' => $lots->map(fn ($l) => [
                'id' => (int) $l->id, 'product_id' => (int) $l->product_id,
                'product_variant_id' => $this->nullableId($l->product_variant_id),
                'initial_quantity' => (int) $l->initial_quantity, 'quantity_on_hand' => (int) $l->quantity_on_hand,
                'expiration_date' => $l->expiration_date,
            ])->values()->all(),
            'customers' => $customers,
            'case' => $tag === null ? null : ['tag' => $tag, 'matching_orders' => count($selected), 'orders' => $selected],
        ];
    }

    private function order(object $order, Collection $items, Collection $lots, int $productId, ?int $variantId): array
    {
        $payments = $this->bounded($this->table('payments')->where('order_id', $order->id),
            ['id', 'order_id', 'method', 'status', 'amount', 'currency', 'paid_at', 'refunded_at', 'provider'], 16);
        $refunds = $this->bounded($this->table('order_refunds')->where('order_id', $order->id), ['id', 'order_id', 'amount'], 16);
        $refundSum = $this->table('order_refunds')->where('order_id', $order->id)->selectRaw('COALESCE(SUM(amount), 0.00) AS total')->first();
        $movements = $this->bounded($this->table('inventory_movements')->where('order_id', $order->id),
            ['id', 'order_id', 'product_id', 'product_variant_id', 'type', 'quantity_change', 'balance_after'], 64);
        foreach ($movements as $movement) {
            abort_unless((int) $movement->product_id === $productId && $this->nullableId($movement->product_variant_id) === $variantId, 409);
        }
        $movementIds = $movements->pluck('id')->all();
        $itemIds = $items->pluck('id')->all();
        $lotMovements = $this->bounded($this->table('inventory_lot_movements')->where(function ($query) use ($order, $movementIds, $itemIds) {
            $query->where('order_id', $order->id)->orWhereIn('inventory_movement_id', $movementIds)->orWhereIn('order_item_id', $itemIds);
        }), ['id', 'order_id', 'order_item_id', 'inventory_lot_id', 'inventory_movement_id', 'quantity_change', 'balance_after'], 64);
        foreach ($lotMovements as $movement) {
            $lot = $lots->firstWhere('id', $movement->inventory_lot_id);
            abort_unless($lot && (int) $lot->product_id === $productId
                && $this->nullableId($lot->product_variant_id) === $variantId
                && ($movement->order_id === null || (int) $movement->order_id === (int) $order->id)
                && ($movement->order_item_id === null || in_array((int) $movement->order_item_id, array_map('intval', $itemIds), true))
                && in_array((int) $movement->inventory_movement_id, array_map('intval', $movementIds), true), 409);
        }
        $result = [
            'id' => (int) $order->id,
            'status' => $this->known($order->status, ['pending', 'processing', 'completed', 'cancelled']),
            'payment_status' => $this->known($order->payment_status, ['unpaid', 'pending', 'paid', 'failed', 'partially_refunded', 'refunded']),
            'delivery_status' => $this->known($order->delivery_status, ['pending', 'preparing', 'shipped', 'out_for_delivery', 'delivered', 'returned', 'cancelled']),
            'payment_method' => 'cash_on_delivery', 'delivery_method' => 'store_pickup', 'currency' => 'EGP',
        ];
        foreach (['subtotal', 'discount_total', 'shipping_total', 'tax_total', 'grand_total', 'refund_total'] as $field) {
            $result[$field] = $this->money($order->$field);
        }
        $result['items'] = $items->map(fn ($i) => $this->item($i, true))->all();
        $result['payments'] = $payments->map(fn ($p) => [
            'id' => (int) $p->id, 'order_id' => (int) $p->order_id,
            'method' => $this->known($p->method, ['cash_on_delivery', 'bank_transfer', 'online_payment', 'pos_cash', 'pos_card_terminal']),
            'status' => $this->known($p->status, ['pending', 'authorized', 'paid', 'failed', 'refunded']),
            'amount' => $this->money($p->amount), 'currency' => $this->known($p->currency, ['EGP']),
            'paid' => $p->paid_at !== null, 'refunded' => $p->refunded_at !== null, 'provider_present' => $p->provider !== null,
        ])->values()->all();
        $result['refund_count'] = $refunds->count();
        $result['refund_ledger_total'] = $this->money($refundSum->total);
        $result['refunds'] = $refunds->map(fn ($r) => ['id' => (int) $r->id, 'order_id' => (int) $r->order_id, 'amount' => $this->money($r->amount)])->values()->all();
        $result['inventory_movements'] = $movements->map(fn ($m) => [
            'id' => (int) $m->id, 'order_id' => (int) $m->order_id, 'product_id' => (int) $m->product_id,
            'product_variant_id' => $this->nullableId($m->product_variant_id),
            'type' => $this->known($m->type, ['order_out', 'refund_restock', 'purchase_in', 'purchase_reversal', 'order_reservation', 'reservation_release', 'adjustment', 'damage', 'lost', 'return_restock']),
            'quantity_change' => (int) $m->quantity_change, 'balance_after' => (int) $m->balance_after,
        ])->values()->all();
        $result['lot_movements'] = $lotMovements->map(fn ($m) => [
            'id' => (int) $m->id, 'order_id' => $this->nullableId($m->order_id), 'order_item_id' => $this->nullableId($m->order_item_id),
            'inventory_lot_id' => (int) $m->inventory_lot_id, 'inventory_movement_id' => (int) $m->inventory_movement_id,
            'quantity_change' => (int) $m->quantity_change, 'balance_after' => (int) $m->balance_after,
        ])->values()->all();
        return $result;
    }

    private function item(object $item, bool $ordered): array
    {
        $result = ['id' => (int) $item->id, 'product_id' => (int) $item->product_id,
            'product_variant_id' => $this->nullableId($item->product_variant_id),
            'quantity' => (int) $item->quantity, 'unit_price' => $this->money($item->unit_price)];
        if ($ordered) {
            $result['order_id'] = (int) $item->order_id;
            $result['line_total'] = $this->money($item->line_total);
        }
        return $result;
    }

    private function assertPair(int $productId, ?int $variantId): void
    {
        abort_unless(isset(self::PRODUCTS[$productId])
            && ($variantId === null || ($productId === 19 && isset(self::VARIANTS[$variantId]))), 409);
    }

    private function table(string $table): Builder
    {
        return DB::connection()->table($table)->useWritePdo();
    }

    private function bounded(Builder $query, array $columns, int $limit): Collection
    {
        $rows = $query->orderBy('id')->limit($limit + 1)->get($columns);
        abort_unless($rows->count() <= $limit, 409);
        return $rows;
    }

    private function money(mixed $value): string
    {
        // Never route MySQL DECIMAL through floating point.
        abort_unless(is_string($value) || is_int($value), 503);
        abort_unless(preg_match('/\A(-?\d+)(?:\.(\d{1,2}))?\z/', (string) $value, $match) === 1, 503);
        return $match[1].'.'.str_pad($match[2] ?? '', 2, '0');
    }

    private function known(string $value, array $allowed): string
    {
        abort_unless(in_array($value, $allowed, true), 409);
        return $value;
    }

    private function nullableId(mixed $value): ?int
    {
        return $value === null ? null : (int) $value;
    }
}
