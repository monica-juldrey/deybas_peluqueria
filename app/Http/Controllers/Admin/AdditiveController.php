<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreAdditiveRequest;
use App\Models\Additive;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class AdditiveController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Admin/Additives/Index', [
            'additives' => Additive::latest()->get(),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Admin/Additives/Create');
    }

    public function store(StoreAdditiveRequest $request): RedirectResponse
    {
        Additive::create($request->validated());

        return redirect()->route('admin.additives.index');
    }

    public function edit(Additive $additive): Response
    {
        return Inertia::render('Admin/Additives/Edit', [
            'additive' => $additive,
        ]);
    }

    public function update(StoreAdditiveRequest $request, Additive $additive): RedirectResponse
    {
        $additive->update($request->validated());

        return redirect()->route('admin.additives.index');
    }

    public function destroy(Additive $additive): RedirectResponse
    {
        $additive->delete();

        return redirect()->route('admin.additives.index');
    }
}
