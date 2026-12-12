<?php

namespace App\Http\Controllers;

use App\Models\Campaign;
use App\Models\CampaignContact;
use App\Models\DailyReport;
use App\Models\EmailMessage;
use App\Models\ScheduledFollowUp;
use App\Models\WeeklyReport;
use App\Services\ApplicationSettingsService;
use App\Services\AuditLogger;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class ReportExportController extends Controller
{
    public function dailyPdf(DailyReport $dailyReport)
    {
        abort_unless(auth()->user()?->can('reports.export'), 403);
        $dailyReport->load(['items.campaign', 'items.contact', 'generator']);

        app(AuditLogger::class)->log('report.exported', $dailyReport, newValues: ['format' => 'pdf']);

        return Pdf::loadView('reports.pdf', [
            'report' => $dailyReport,
            'type' => 'daily',
            'title' => 'Daily outreach report',
            'period' => $dailyReport->report_date->format('l, j F Y'),
        ])->setPaper('a4')->download('ites-reach-daily-'.$dailyReport->report_date->toDateString().'.pdf');
    }

    public function weeklyPdf(WeeklyReport $weeklyReport)
    {
        abort_unless(auth()->user()?->can('reports.export'), 403);
        $weeklyReport->load(['items.campaign', 'items.contact', 'generator']);

        app(AuditLogger::class)->log('report.exported', $weeklyReport, newValues: ['format' => 'pdf']);

        return Pdf::loadView('reports.pdf', [
            'report' => $weeklyReport,
            'type' => 'weekly',
            'title' => 'Weekly outreach report',
            'period' => $weeklyReport->period_start_at->setTimezone($weeklyReport->timezone)->format('D j M, H:i')
                .' – '.$weeklyReport->period_end_at->setTimezone($weeklyReport->timezone)->format('D j M, H:i'),
        ])->setPaper('a4')->download('ites-reach-weekly-'.$weeklyReport->week_start->toDateString().'-v'.$weeklyReport->version.'.pdf');
    }

    public function campaignPdf(Campaign $campaign)
    {
        abort_unless(auth()->user()?->can('view', $campaign), 403);

        $campaign->load(['creator', 'owner', 'emailAccount', 'template', 'followUpRule']);

        $recipients = $campaign->campaignContacts()
            ->with([
                'contact:id,first_name,last_name,email,position',
                'messages' => fn ($query) => $query->incoming()->orderByDesc('received_at'),
                'scheduledFollowUps' => fn ($query) => $query
                    ->where('status', ScheduledFollowUp::STATUS_PENDING)
                    ->orderBy('scheduled_for'),
            ])
            ->orderBy('id')
            ->get()
            ->map(function (CampaignContact $member): array {
                $lastReply = $member->messages->first();
                $responded = $member->responded_at !== null
                    || $member->status === CampaignContact::STATUS_RESPONDED
                    || $lastReply !== null;

                $status = match (true) {
                    $responded => 'Responded',
                    $member->status === CampaignContact::STATUS_BOUNCED => 'Bounced',
                    $member->status === CampaignContact::STATUS_FAILED => 'Failed',
                    $member->status === CampaignContact::STATUS_UNSUBSCRIBED => 'Unsubscribed',
                    $member->initial_sent_at !== null => 'No response',
                    default => 'Not sent yet',
                };

                return [
                    'id' => $member->id,
                    'name' => $member->contact?->full_name ?? 'Deleted contact',
                    'email' => $member->contact?->email ?? '—',
                    'position' => $member->contact?->position,
                    'status' => $status,
                    'responded' => $responded,
                    'initial_sent_at' => $member->initial_sent_at,
                    'last_contacted_at' => $member->last_contacted_at,
                    'last_reply_at' => $lastReply?->received_at,
                    'last_reply_text' => $lastReply?->responseText(600),
                    'reply_count' => $member->messages->count(),
                    'next_send_at' => $member->scheduledFollowUps->first()?->scheduled_for,
                ];
            })
            ->sortByDesc(fn (array $row) => $row['responded'])
            ->values();

        $outgoing = $campaign->messages()->outgoing()->successful();

        $summary = [
            'recipients' => $recipients->count(),
            'delivered' => (clone $outgoing)->count(),
            'opened' => (clone $outgoing)->where('open_count', '>', 0)->count(),
            'clicked' => (clone $outgoing)->where('click_count', '>', 0)->count(),
            'responded' => $recipients->where('responded', true)->count(),
            'no_response' => $recipients->where('status', 'No response')->count(),
            'not_sent' => $recipients->where('status', 'Not sent yet')->count(),
            'bounced' => $recipients->whereIn('status', ['Bounced', 'Failed'])->count(),
            'unsubscribed' => $recipients->where('status', 'Unsubscribed')->count(),
            'repeat_sent' => $campaign->messages()->outgoing()->where('kind', EmailMessage::KIND_FOLLOW_UP)->successful()->count(),
        ];

        app(AuditLogger::class)->log('campaign.report_exported', $campaign, newValues: [
            'format' => 'pdf',
            'recipients' => $summary['recipients'],
        ]);

        $timezone = $campaign->timezone ?: app(ApplicationSettingsService::class)->timezone();

        $nextSend = $campaign->scheduledFollowUps()
            ->with('contact:id,first_name,last_name')
            ->where('status', ScheduledFollowUp::STATUS_PENDING)
            ->orderBy('scheduled_for')
            ->first();

        return Pdf::loadView('reports.campaign-pdf', [
            'campaign' => $campaign,
            'recipients' => $recipients,
            'summary' => $summary,
            'nextSend' => $nextSend,
            'generatedAt' => CarbonImmutable::now($timezone),
            'timezone' => $timezone,
        ])->setPaper('a4', 'landscape')->download('ites-reach-campaign-'.$campaign->id.'.pdf');
    }

    public function dailyExcel(DailyReport $dailyReport)
    {
        abort_unless(auth()->user()?->can('reports.export'), 403);
        $dailyReport->load(['items.campaign', 'generator']);

        app(AuditLogger::class)->log('report.exported', $dailyReport, newValues: ['format' => 'xlsx']);

        return $this->excel(
            'Daily report · '.$dailyReport->report_date->format('j M Y'),
            $dailyReport->summary,
            $dailyReport->generator?->name ?? 'System',
            'ites-reach-daily-'.$dailyReport->report_date->toDateString().'.xlsx',
        );
    }

    public function weeklyExcel(WeeklyReport $weeklyReport)
    {
        abort_unless(auth()->user()?->can('reports.export'), 403);
        $weeklyReport->load(['items.campaign', 'generator']);

        app(AuditLogger::class)->log('report.exported', $weeklyReport, newValues: ['format' => 'xlsx']);

        return $this->excel(
            'Weekly report · week of '.$weeklyReport->week_start->format('j M Y').' · v'.$weeklyReport->version,
            $weeklyReport->summary,
            $weeklyReport->generator?->name ?? 'System',
            'ites-reach-weekly-'.$weeklyReport->week_start->toDateString().'-v'.$weeklyReport->version.'.xlsx',
        );
    }

    private function excel(string $title, array $summary, string $generatedBy, string $filename)
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Report');

        $sheet->setCellValue('A1', $title);
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $sheet->mergeCells('A1:E1');

        $rows = [
            ['Generated', now()->toDateTimeString()],
            ['Generated by', $generatedBy],
            ['Emails sent', $summary['sent'] ?? 0],
            ['Initial emails', $summary['initial_sent'] ?? 0],
            ['Repeat emails', $summary['follow_ups_sent'] ?? 0],
            ['Replies', $summary['replies'] ?? 0],
            ['Response rate (%)', $summary['response_rate'] ?? 0],
            ['Bounces', $summary['bounces'] ?? 0],
            ['Failed sends', $summary['failed'] ?? 0],
            ['New contacts', $summary['new_contacts'] ?? 0],
            ['Unsubscribes', $summary['unsubscribed'] ?? 0],
            ['Replies needing review', $summary['needs_review'] ?? 0],
        ];

        $row = 3;

        foreach ($rows as [$label, $value]) {
            $sheet->setCellValue('A'.$row, $label);
            $sheet->setCellValue('B'.$row, $value);
            $sheet->getStyle('A'.$row)->getFont()->setBold(true);
            $row++;
        }

        $row += 1;
        $sheet->setCellValue('A'.$row, 'Campaign performance');
        $sheet->getStyle('A'.$row)->getFont()->setBold(true)->setSize(11);
        $row++;

        $headers = ['Campaign', 'Status', 'Sent', 'Replies', 'Response rate (%)'];
        $sheet->fromArray($headers, null, 'A'.$row);
        $sheet->getStyle('A'.$row.':E'.$row)->getFont()->setBold(true);
        $row++;

        foreach (($summary['campaigns'] ?? []) as $campaign) {
            $sheet->fromArray([
                $campaign['name'],
                $campaign['status'],
                $campaign['sent'],
                $campaign['replies'],
                $campaign['response_rate'],
            ], null, 'A'.$row);
            $row++;
        }

        foreach (range('A', 'E') as $column) {
            $sheet->getColumnDimension($column)->setAutoSize(true);
        }

        return response()->streamDownload(function () use ($spreadsheet) {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }
}
