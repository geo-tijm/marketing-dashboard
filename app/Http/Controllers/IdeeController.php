<?php

namespace App\Http\Controllers;

use App\Models\Idee;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class IdeeController extends Controller
{
    public const SOORT_NAMEN = [
        'verhaal' => 'Verhaal',
        'onderzoek' => 'Onderzoek',
        'aankondiging' => 'Aankondiging',
        'terugkoppeling' => 'Terugkoppeling',
        'update' => 'Update',
    ];

    public function index()
    {
        $alle = Idee::with('post:id,haak,status')->orderBy('opvolgen_op')->orderByDesc('id')->get();

        return view('ideeen', [
            'klaar' => $alle->where('status', 'klaar'),
            'wacht' => $alle->where('status', 'wacht'),
            'gedaan' => $alle->whereIn('status', ['uitgewerkt', 'vervallen'])->sortByDesc('updated_at')->take(20),
        ]);
    }

    public function opslaan(Request $request)
    {
        $data = $request->validate([
            'titel' => ['required', 'string', 'max:255'],
            'wacht_op' => ['nullable', 'string', 'max:2000'],
            'opvolgen_op' => ['nullable', 'date'],
        ]);
        Idee::create($data + ['status' => empty($data['wacht_op']) ? 'klaar' : 'wacht', 'soort' => 'verhaal']);

        return back()->with('melding', 'Idee bewaard. Claude kijkt ernaar bij de volgende ronde.');
    }

    public function status(Request $request, Idee $idee)
    {
        $idee->update($request->validate(['status' => ['required', Rule::in(Idee::STATUSSEN)]]));

        return back()->with('melding', match ($idee->status) {
            'klaar' => 'Op klaar gezet. Claude schrijft er bij de volgende ronde een concept van.',
            'vervallen' => 'Idee weggezet.',
            default => 'Bijgewerkt.',
        });
    }
}
