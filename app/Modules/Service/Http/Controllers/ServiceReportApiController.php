<?php

namespace App\Modules\Service\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Service\Services\ServiceReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ServiceReportApiController extends Controller
{
    public function daily(Request $request, ServiceReportService $reports): JsonResponse
    {
        $request->validate(['date' => ['sometimes', 'required', 'date_format:Y-m-d']]);

        return $this->report($request, $reports, 'daily', $request->query('date'));
    }

    public function monthly(Request $request, ServiceReportService $reports): JsonResponse
    {
        $request->validate(['month' => ['sometimes', 'required', 'date_format:Y-m']]);
        $month = $request->query('month');

        return $this->report($request, $reports, 'monthly', $month ? $month.'-01' : null);
    }

    public function gptReport(Request $request, ServiceReportService $reports, string $period): JsonResponse
    {
        $monthly = $period === 'monthly';
        $dateKey = $monthly ? 'month' : 'date';
        $input = $request->validate([
            $dateKey => ['sometimes', 'required', $monthly ? 'date_format:Y-m' : 'date_format:Y-m-d'],
            $monthly ? 'date' : 'month' => ['prohibited'],
            'section' => ['sometimes', 'required', 'in:summary,orders,services,staff,clients,invoices'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
        ]);
        $date = $input[$dateKey] ?? null;
        $range = $reports->range($period, $monthly && $date ? $date.'-01' : $date);
        $section = $input['section'] ?? 'summary';
        $page = (int) ($input['page'] ?? 1);
        $perPage = (int) ($input['per_page'] ?? 10);
        $data = $reports->build($range['start'], $range['end'], includeHistory: false, section: $section, page: $page, perPage: $perPage);
        $meta = ['period' => $period] + $data['meta'];

        if ($section === 'summary') {
            unset($data['uninvoiced']['clients'], $data['invoices']['records']);
            return response()->json([
                'meta' => $meta,
                'summary' => $data['kpis'],
                'uninvoiced' => $data['uninvoiced'],
                'invoices' => $data['invoices'],
            ]);
        }
        if ($section === 'orders') {
            return response()->json(['meta' => $meta, 'section' => $section] + $this->ordersPage($reports, $range, $perPage, $page));
        }
        $rows = match ($section) {
            'clients' => $data['uninvoiced']['clients'],
            'invoices' => $data['invoices']['records'],
            default => $data[$section],
        };

        return response()->json(['meta' => $meta, 'section' => $section, 'data' => $rows] + $data['pagination']);
    }

    private function report(Request $request, ServiceReportService $reports, string $period, ?string $date): JsonResponse
    {
        $request->validate([
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);
        $range = $reports->range($period, $date);
        $data = $reports->build($range['start'], $range['end'], null, false);
        return response()->json([
            'meta' => ['period' => $period] + $data['meta'],
            'summary' => $data['kpis'],
            'uninvoiced' => $data['uninvoiced'],
            'invoices' => $data['invoices'],
            'services' => $data['services'],
            'staff' => $data['staff'],
            'orders' => $this->ordersPage($reports, $range, (int) $request->query('per_page', 100), (int) $request->query('page', 1)),
        ]);
    }

    private function ordersPage(ServiceReportService $reports, array $range, int $perPage, int $page): array
    {
        $orders = $reports->ordersForPeriod($range['start'], $range['end'])
            ->with(['items', 'staff:id,name', 'invoice:id,number'])
            ->orderByRaw('COALESCE(completed_at, created_at) ASC')->orderBy('id')
            ->paginate($perPage, page: $page);

        return [
            'current_page' => $orders->currentPage(),
            'last_page' => $orders->lastPage(),
            'per_page' => $orders->perPage(),
            'total' => $orders->total(),
            'data' => $orders->getCollection()->map(fn ($order) => [
                'id' => $order->id,
                'status' => $order->status,
                'customer_id' => $order->service_customer_id,
                'customer_name' => $order->customer_name,
                'vehicle_number' => $order->vehicle_number,
                'operator_name' => $order->staff?->name,
                'total' => round((float) $order->total, 2),
                'payment_method' => $order->payment_method,
                'payment_status' => $order->payment_status,
                'invoice_number' => $order->invoice?->number,
                'created_at' => $order->created_at->copy()->setTimezone($reports->timezone())->toIso8601String(),
                'completed_at' => $order->completed_at?->copy()->setTimezone($reports->timezone())->toIso8601String(),
                'items' => $order->items->map(fn ($item) => [
                    'name' => $item->name, 'unit' => $item->unit,
                    'quantity' => (float) $item->quantity, 'unit_price' => (float) $item->unit_price,
                    'line_total' => (float) $item->line_total,
                ])->all(),
            ])->all(),
        ];
    }
}
