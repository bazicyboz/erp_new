<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\NumberSeries;
use App\Models\Project;
use App\Models\SalesDocument;
use App\Models\User;
use App\Services\Projects;
use App\Services\Sales;
use App\Support\Money;
use Illuminate\Database\Seeder;

/** Sample projects and five weeks of timesheets, for local testing and screenshots only. */
class DemoProjectsSeeder extends Seeder
{
    public function run(Projects $projects, Sales $sales): void
    {
        $u = fn (string $name) => User::where('email', $name.'@example.com')->firstOrFail();
        foreach (['admin' => 250, 'sara' => 140, 'omar' => 100, 'priya' => 180, 'james' => 110, 'lina' => 120, 'arjun' => 115, 'fatima' => 95] as $who => $aed) {
            $u($who)->update(['hourly_cost' => $aed * 100]);
        }
        $customer = fn (string $name) => Customer::where('name', $name)->value('id');

        $make = function (array $data, array $members = [], array $tasks = ['Design', 'Development', 'Testing', 'Project management']) use ($u) {
            $project = Project::create($data + ['code' => NumberSeries::take('project'), 'status' => 'active', 'created_by' => $u('admin')->id]);
            $project->members()->sync(collect($members)->mapWithKeys(fn ($rate, $who) => [$u($who)->id => ['hourly_rate' => $rate ? $rate * 100 : null]])->all());
            foreach ($tasks as $i => $name) {
                $project->tasks()->create(['name' => $name, 'sort' => $i, 'is_billable' => $project->billing_type !== 'internal' && $name !== 'Internal review']);
            }

            return $project;
        };

        $p = [
            'crm' => $make(['name' => 'Al Noor CRM build', 'customer_id' => $customer('Al Noor Trading'), 'manager_id' => $u('priya')->id,
                'billing_type' => 'fixed', 'contract_value' => Money::parse('300000'), 'budget_hours' => 900, 'start_date' => '2026-09-15', 'end_date' => '2027-02-28',
                'description' => 'Three phases: core CRM, integrations, reporting.'], ['priya' => null, 'fatima' => null, 'lina' => null]),
            'gulf' => $make(['name' => 'Gulf Logistics tracking app', 'customer_id' => $customer('Gulf Logistics'), 'manager_id' => $u('priya')->id,
                'billing_type' => 'time', 'hourly_rate' => Money::parse('350'), 'budget_hours' => 400, 'start_date' => '2026-10-01'],
                ['priya' => 450, 'lina' => null, 'fatima' => 300], ['Design', 'Development', 'Testing', 'Project management', 'Internal review']),
            'palm' => $make(['name' => 'Palm Retail mobile app', 'customer_id' => $customer('Palm Retail Group'), 'manager_id' => $u('priya')->id,
                'billing_type' => 'fixed', 'contract_value' => Money::parse('360000'), 'budget_hours' => 1100, 'start_date' => '2026-08-01'], ['lina' => null, 'priya' => null]),
            'harbour' => $make(['name' => 'Capital Harbour data platform', 'customer_id' => $customer('Capital Harbour Services'), 'manager_id' => $u('admin')->id,
                'billing_type' => 'fixed', 'contract_value' => Money::parse('225000'), 'budget_hours' => 600, 'start_date' => '2026-10-20'], []),
            'erp' => $make(['name' => 'Company ERP rollout', 'manager_id' => $u('admin')->id, 'billing_type' => 'internal', 'budget_hours' => 120,
                'description' => 'Setting up this ERP for the company.'], [], ['Setup', 'Training']),
        ];
        Project::whereKey($p['erp']->id)->update(['status' => 'planned']);

        // Link the fixed-price invoices already raised to their projects.
        foreach (['CRM build phase' => 'crm', 'Mobile app milestone' => 'palm', 'Data platform phase' => 'harbour', 'Process review' => 'gulf'] as $text => $key) {
            $ids = SalesDocument::whereHas('lines', fn ($q) => $q->where('description', 'like', $text.'%'))->pluck('id');
            SalesDocument::whereIn('id', $ids)->orWhereIn('related_id', $ids)->update(['project_id' => $p[$key]->id]);
        }

        $task = fn (string $key, string $name) => $p[$key]->tasks()->where('name', $name)->value('id');
        $week = function (string $who, string $monday, array $rows, string $status) use ($projects, $u, $p, $task) {
            $sheet = $projects->sheetFor($u($who), $monday);
            $projects->saveWeek($sheet, array_map(fn ($r) => [
                'project_id' => $p[$r[0]]->id, 'project_task_id' => $task($r[0], $r[1]), 'is_billable' => true,
                'note' => $r[3] ?? null, 'days' => array_map(fn ($h) => $h ? (string) $h : null, $r[2]),
            ], $rows));
            if ($status !== 'draft') {
                $projects->submit($sheet);
            }
            if ($status === 'approved') {
                $projects->approve($sheet, $who === 'priya' ? $u('admin') : $u('priya'));
            }
        };

        $weeks = ['2026-11-16', '2026-11-23', '2026-11-30', '2026-12-07'];
        foreach ($weeks as $i => $monday) {
            $week('lina', $monday, [
                ['gulf', 'Development', [6, 7, 6.5, 7, 5], $i === 0 ? 'Driver app screens' : null],
                ['palm', 'Development', [2, 1, 1.5, 1, 2.5]],
            ], 'approved');
            $week('fatima', $monday, [
                ['gulf', 'Testing', [4, 3.5, 4, 5, 3]],
                ['crm', 'Testing', [4, 4.5, 4, 3, 4]],
            ], 'approved');
            $week('priya', $monday, [
                ['gulf', 'Project management', [2, 1.5, 2, 1, 1.5]],
                ['gulf', 'Internal review', [0, 1, 0, 1, 0]],
                ['crm', 'Project management', [3, 3, 2.5, 3, 2]],
                ['palm', 'Design', [2, 2.5, 3, 2, 3]],
            ], 'approved');
        }
        $week('admin', '2026-12-07', [['erp', 'Setup', [2, 0, 1.5, 0, 1]], ['harbour', 'Project management', [1, 1, 0, 1, 0]]], 'approved');
        $week('lina', '2026-12-14', [['gulf', 'Development', [7, 6, 7.5, 6]], ['palm', 'Development', [1, 2, 0.5, 1]]], 'submitted');
        $week('fatima', '2026-12-14', [['gulf', 'Testing', [4, 4, 5, 4]], ['crm', 'Testing', [4, 3.5, 3, 4]]], 'submitted');
        $week('priya', '2026-12-14', [['gulf', 'Project management', [2, 1, 2, 1.5]], ['crm', 'Project management', [3, 3, 2, 3]]], 'draft');

        // Bill the first two weeks of Gulf Logistics hours and issue the invoice.
        $invoice = $projects->billHours($p['gulf'], '2026-11-29', $u('sara'));
        $sales->issue($invoice, $u('sara'));
    }
}
