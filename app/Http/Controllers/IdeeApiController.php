<?php

namespace App\Http\Controllers;

use App\Models\Bijlage;
use App\Models\Idee;
use App\Models\Post;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

// API voor Claude: ideeën bijhouden en je eigen foto's ophalen
class IdeeApiController extends Controller
{
    private function regels(bool $nieuw): array
    {
        $soms = $nieuw ? 'required' : 'sometimes';

        return [
            'ref' => ['nullable', 'string', 'max:255'],
            'titel' => [$soms, 'string', 'max:255'],
            'haak' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'soort' => ['sometimes', Rule::in(Idee::SOORTEN)],
            'status' => ['sometimes', Rule::in(Idee::STATUSSEN)],
            'wacht_op' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'opvolgen_op' => ['sometimes', 'nullable', 'date'],
            'notitie' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'werk_item_id' => ['sometimes', 'nullable', 'exists:werk_items,id'],
            'post_id' => ['sometimes', 'nullable', 'exists:posts,id'],
        ];
    }

    // Alle ideeën die nog open staan (wacht of klaar), met hun context
    public function index()
    {
        return response()->json([
            'ideeen' => Idee::whereIn('status', ['wacht', 'klaar'])->orderBy('opvolgen_op')->orderBy('id')->get(),
            'recent_afgerond' => Idee::whereIn('status', ['uitgewerkt', 'vervallen'])
                ->where('updated_at', '>=', now()->subDays(30))->get(['id', 'ref', 'titel', 'status', 'post_id']),
        ]);
    }

    // Aanmaken, of bijwerken als de ref al bestaat (de taak mag twee keer draaien)
    public function opslaan(Request $request)
    {
        $data = $request->validate($this->regels(true));

        if (! empty($data['ref']) && $bestaand = Idee::where('ref', $data['ref'])->first()) {
            return response()->json(['id' => $bestaand->id, 'nieuw' => false]);
        }

        $idee = Idee::create($data);

        return response()->json(['id' => $idee->id, 'nieuw' => true]);
    }

    public function bijwerken(Request $request, Idee $idee)
    {
        $data = $request->validate($this->regels(false));
        if (($data['post_id'] ?? null) && ! array_key_exists('status', $data)) {
            $data['status'] = 'uitgewerkt';
        }
        $idee->update($data);

        return response()->json(['id' => $idee->id, 'status' => $idee->status]);
    }

    public function bijlage(Bijlage $bijlage)
    {
        abort_unless(Storage::disk('local')->exists($bijlage->pad), 404);

        return Storage::disk('local')->download($bijlage->pad, 'bijlage-'.$bijlage->id.'.'.pathinfo($bijlage->pad, PATHINFO_EXTENSION));
    }
}
