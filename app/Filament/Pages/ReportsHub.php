<?php

namespace App\Filament\Pages;

use App\Reports\ReportRegistry;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;

/** Entry page of the Reports module: lists the reports the signed-in user may open. */
class ReportsHub extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentChartBar;

    protected static string|\UnitEnum|null $navigationGroup = 'Reports';

    protected static ?string $navigationLabel = 'Detailed Reports';

    protected static ?string $title = 'Reports';

    protected static ?string $slug = 'reports';

    protected static ?int $navigationSort = 20;

    protected string $view = 'filament.pages.reports-hub';

    /** @return array<string, array<int, array{key: string, title: string, description: string, url: string}>> */
    public function getGroups(): array
    {
        $user = Auth::user();
        $reports = ReportRegistry::availableTo($user)->map(fn ($r) => [
            'key' => $r->key(),
            'title' => $r->title(),
            'description' => $r->description(),
            'url' => ReportViewer::getUrl(['report' => $r->key()]),
            'consumption' => $r->adminOnly(),
        ])->values();

        return array_filter([
            'Stock and transactions' => $reports->reject(fn ($r) => $r['consumption'])->values()->all(),
            'Consumption (Admin only)' => $reports->filter(fn ($r) => $r['consumption'])->values()->all(),
        ]);
    }
}
