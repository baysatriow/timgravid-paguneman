<?php

namespace App\Services\Assistant;

use App\Models\FamilyRelationship;
use App\Models\Order;
class FamilyGraphService
{
    public function trace(Order $order, int $maxDepth = 3, bool $publicOnly = false): array
    {
        $maxDepth = min(max(0, $maxDepth), 3);
        $visited = [(string) $order->id => $order];
        $frontier = [(string) $order->id];
        $members = [];
        $links = [];

        for ($depth = 1; $depth <= $maxDepth && $frontier !== []; $depth++) {
            $edges = FamilyRelationship::query()
                ->whereNotNull('verified_at')
                ->where(function ($query) use ($frontier): void {
                    $query->whereIn('order_id', $frontier)->orWhereIn('related_order_id', $frontier);
                })
                ->whereHas('order', function ($query) use ($publicOnly): void {
                    $query->whereNotNull('burial_date')->where('status', '!=', 'cancelled');

                    if ($publicOnly) {
                        $query->where('assistant_public_approved', true);
                    }
                })
                ->whereHas('relatedOrder', function ($query) use ($publicOnly): void {
                    $query->whereNotNull('burial_date')->where('status', '!=', 'cancelled');

                    if ($publicOnly) {
                        $query->where('assistant_public_approved', true);
                    }
                })
                ->with([
                    'order.block.location',
                    'relatedOrder.block.location',
                ])
                ->get();

            $nextFrontier = [];

            foreach ($edges as $edge) {
                $fromId = (string) $edge->order_id;
                $toId = (string) $edge->related_order_id;

                foreach ($frontier as $currentId) {
                    if ($currentId !== $fromId && $currentId !== $toId) {
                        continue;
                    }

                    $nextId = $currentId === $fromId ? $toId : $fromId;

                    if (isset($visited[$nextId])) {
                        continue;
                    }

                    $nextOrder = $currentId === $fromId ? $edge->relatedOrder : $edge->order;

                    if (! $nextOrder) {
                        continue;
                    }

                    $visited[$nextId] = $nextOrder;
                    $members[] = $nextOrder;
                    $nextFrontier[] = $nextId;
                    $links[] = [
                        'from' => $edge->order,
                        'to' => $edge->relatedOrder,
                        'relationship_type' => $edge->relationship_type,
                        'depth' => $depth,
                    ];
                }
            }

            $frontier = array_values(array_unique($nextFrontier));
        }

        return ['root' => $order, 'members' => $members, 'links' => $links];
    }

    public function wouldCreateCycle(int $orderId, int $relatedOrderId): bool
    {
        if ($orderId === $relatedOrderId) {
            return true;
        }

        $visited = [(string) $relatedOrderId => true];
        $frontier = [(string) $relatedOrderId];

        while ($frontier !== []) {
            $edges = FamilyRelationship::query()
                ->whereNotNull('verified_at')
                ->whereIn('order_id', $frontier)
                ->get(['order_id', 'related_order_id']);

            $nextFrontier = [];

            foreach ($edges as $edge) {
                $nextId = (string) $edge->related_order_id;

                if ($nextId === (string) $orderId) {
                    return true;
                }

                if (! isset($visited[$nextId])) {
                    $visited[$nextId] = true;
                    $nextFrontier[] = $nextId;
                }
            }

            $frontier = $nextFrontier;
        }

        return false;
    }
}
