<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateInstructionsRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class InstructionController extends Controller
{
    public function edit(Request $request): Response
    {
        Gate::authorize('manageInstructions', $request->user());

        return Inertia::render('Instructions', [
            'instructions' => $request->user()->custom_instructions,
        ]);
    }

    public function update(UpdateInstructionsRequest $request): RedirectResponse
    {
        $user = $request->user();
        $user->custom_instructions = $request->validated('instructions');
        $user->save();

        return to_route('instructions.edit');
    }
}
