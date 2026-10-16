<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\FamilyRelationship;
use App\Models\Order;
use App\Services\Assistant\FamilyGraphService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AssistantFamilyController extends Controller
{
    public function store(Request $request, Order $order, FamilyGraphService $graph): RedirectResponse
    {
        $validated = $request->validate([
            'related_order_id' => ['required', 'integer'],
            'relationship_type' => ['required', 'in:orang_tua,anak,pasangan,saudara,kerabat_lain'],
        ]);

        $related = Order::query()
            ->whereKey($validated['related_order_id'])
            ->whereNotNull('burial_date')
            ->where('status', '!=', 'cancelled')
            ->first();

        if (! $related) {
            throw ValidationException::withMessages([
                'related_order_id' => 'Pilih catatan makam yang sudah dimakamkan dan tidak dibatalkan.',
            ]);
        }

        if (! $order->burial_date || $order->status === 'cancelled') {
            throw ValidationException::withMessages([
                'order' => 'Hubungan keluarga hanya dapat dibuat pada catatan pemakaman yang sudah terjadi dan tidak dibatalkan.',
            ]);
        }

        if ($order->id === $related->id) {
            throw ValidationException::withMessages([
                'related_order_id' => 'Catatan makam tidak dapat dihubungkan dengan dirinya sendiri.',
            ]);
        }

        DB::transaction(function () use ($request, $order, $related, $validated, $graph): void {
            FamilyRelationship::query()->orderBy('id')->lockForUpdate()->get(['id']);

            if ($graph->wouldCreateCycle((int) $order->id, (int) $related->id)) {
                throw ValidationException::withMessages([
                    'related_order_id' => 'Hubungan ini akan membentuk siklus pada silsilah yang diverifikasi.',
                ]);
            }

            if (FamilyRelationship::query()
                ->where('order_id', $order->id)
                ->where('related_order_id', $related->id)
                ->exists()) {
                throw ValidationException::withMessages([
                    'related_order_id' => 'Hubungan tersebut sudah tercatat.',
                ]);
            }

            FamilyRelationship::create([
                'order_id' => $order->id,
                'related_order_id' => $related->id,
                'relationship_type' => $validated['relationship_type'],
                'verified_by' => $request->user()->id,
                'verified_at' => now(),
            ]);

            \App\Models\ActivityLog::log(
                'ASSISTANT_FAMILY_LINK_CREATE',
                "Verified family link between order #{$order->id} and order #{$related->id}.",
            );
        });

        return back()->with('success', 'Hubungan keluarga diverifikasi dan disimpan.');
    }

    public function destroy(Order $order, FamilyRelationship $relationship): RedirectResponse
    {
        abort_unless(
            (int) $relationship->order_id === (int) $order->id
                || (int) $relationship->related_order_id === (int) $order->id,
            404,
        );

        $fromId = $relationship->order_id;
        $toId = $relationship->related_order_id;

        DB::transaction(function () use ($relationship, $fromId, $toId): void {
            $relationship->delete();
            \App\Models\ActivityLog::log(
                'ASSISTANT_FAMILY_LINK_DELETE',
                "Removed verified family link between order #{$fromId} and order #{$toId}.",
            );
        });

        return back()->with('success', 'Hubungan keluarga terhapus.');
    }

    public function publication(Request $request, Order $order): RedirectResponse
    {
        $validated = $request->validate(['approved' => ['required', 'boolean']]);
        $approved = (bool) $validated['approved'];

        if ($approved && (! $order->burial_date || $order->status === 'cancelled')) {
            throw ValidationException::withMessages([
                'approved' => 'Hanya catatan pemakaman yang sudah terjadi dan tidak dibatalkan yang dapat disetujui untuk publik.',
            ]);
        }

        $order->forceFill([
            'assistant_public_approved' => $approved,
            'assistant_public_approved_by' => $approved ? $request->user()->id : null,
            'assistant_public_approved_at' => $approved ? now() : null,
        ])->save();

        \App\Models\ActivityLog::log(
            'ASSISTANT_PUBLICATION_' . ($approved ? 'APPROVE' : 'REVOKE'),
            "Assistant public publication for order #{$order->id} was " . ($approved ? 'approved' : 'revoked') . '.',
        );

        return back()->with('success', $approved
            ? 'Catatan makam disetujui untuk sumber asisten publik. Sinkronisasi indeks berikutnya akan menerapkannya.'
            : 'Persetujuan publik dicabut. Sinkronisasi indeks berikutnya akan menghapus catatan ini dari sumber publik.');
    }
}
