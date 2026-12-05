@php
    use App\Models\StaffRequest;
    $reqTypes = (array) ($staffRequest->request_types ?? []);
    $budgetReasons = (array) ($staffRequest->budget_reasons ?? []);
    $budgetItems = (array) ($staffRequest->budget_items ?? []);
    $attachTypes = (array) ($staffRequest->attachment_types ?? []);
    $execActions = (array) ($staffRequest->execution_actions ?? []);
    $mark = fn (bool $checked) => $checked ? '☑' : '☐';
    $val = fn ($v, string $fallback = '________________') => filled($v) ? $v : $fallback;
    $money = fn ($v) => ($v !== null && $v !== '') ? number_format((float)$v, 2) : '__________';
    $dateStr = fn ($d) => $d ? \Illuminate\Support\Carbon::parse($d)->format('d/m/Y') : '__/__/____';
    $hasPayrollData = $staffRequest->period_label || $staffRequest->received_amount || $staffRequest->requested_amount || $staffRequest->shortage_amount;
    $hasBudgetData = $staffRequest->hasBudgetRequest();
@endphp
<!DOCTYPE html>
<html lang="km" xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:w="urn:schemas-microsoft-com:office:word">
<head>
    <meta charset="UTF-8">
    <title>{{ $staffRequest->request_number }}</title>
    <!--[if gte mso 9]>
    <xml>
        <w:WordDocument><w:View>Print</w:View><w:Zoom>100</w:Zoom></w:WordDocument>
    </xml>
    <![endif]-->
    <style>
        @page Section1 { size: 595.3pt 841.9pt; margin: 24pt 28pt; }
        div.Section1 { page: Section1; }
        body { font-family: "Khmer OS Siemreap", "Khmer OS Battambang", Arial, sans-serif; font-size: 9pt; color: #0f172a; }
        table.main-form { width: 100%; border-collapse: collapse; table-layout: fixed; }
        table.main-form td, table.main-form th { border: 1pt solid #475569; padding: 3pt 5pt; vertical-align: middle; font-size: 8.5pt; }
        .sec-head { background-color: #f1f5f9; font-weight: bold; }
        table.budget-table { width: 100%; border-collapse: collapse; margin-top: 2pt; }
        table.budget-table th, table.budget-table td { border: 0.75pt solid #94a3b8; padding: 2pt 4pt; font-size: 8pt; }
        table.budget-table th { background-color: #f8fafc; text-align: center; font-weight: bold; }
    </style>
</head>
<body>
<div class="Section1">
    <table style="width:100%; border-bottom: 1.5pt solid #0f172a; margin-bottom: 5pt;">
        <tr>
            <td>
                <div style="font-size: 12pt; font-weight: bold;">KNEAYRNG / KY STORE</div>
                <div style="font-size: 10.5pt; font-weight: bold;">បែបបទស្នើសុំ និងដោះស្រាយសំណើបុគ្គលិក / ស្នើសុំថវិកា</div>
                <div style="font-size: 8pt; color: #475569; font-weight: bold;">STAFF REQUEST, BUDGET REQUEST &amp; ADMINISTRATIVE APPROVAL FORM</div>
            </td>
            <td style="text-align:right; font-size: 8.5pt; vertical-align:bottom;">
                <div><b>លេខសំណើ៖</b> {{ $staffRequest->request_number }}</div>
                <div><b>ថ្ងៃទី៖</b> {{ $dateStr($staffRequest->request_date) }} | <b>សាខា៖</b> {{ $val($staffRequest->location_name ?: $staffRequest->branch?->name) }}</div>
            </td>
        </tr>
    </table>

    <table class="main-form">
        <tr><td colspan="3" class="sec-head">១. ព័ត៌មានអ្នកស្នើសុំ / បុគ្គលិក</td></tr>
        <tr>
            <td style="width:34%">ឈ្មោះ៖ <b>{{ $val($staffRequest->employee_name) }}</b></td>
            <td style="width:33%">អត្តលេខ៖ {{ $val($staffRequest->employee_code) }}</td>
            <td style="width:33%">តួនាទី៖ {{ $val($staffRequest->position_name) }}</td>
        </tr>
        <tr>
            <td>ផ្នែក៖ {{ $val($staffRequest->department_name ?: $staffRequest->department?->dept_name) }}</td>
            <td>ប្រធានផ្នែក៖ {{ $val($staffRequest->dept_head_name) }}</td>
            <td>ទូរស័ព្ទ៖ {{ $val($staffRequest->phone) }}</td>
        </tr>
        <tr><td colspan="3" class="sec-head">២. ប្រភេទសំណើ</td></tr>
        <tr>
            <td colspan="3">
                {{ $mark(in_array('salary_adjustment', $reqTypes, true)) }} កែតម្រូវប្រាក់ខែ &nbsp;
                {{ $mark(in_array('salary_shortage', $reqTypes, true)) }} ប្រាក់ខែបើកខ្វះ &nbsp;
                {{ $mark(in_array('ot', $reqTypes, true)) }} OT &nbsp;
                {{ $mark(in_array('commission', $reqTypes, true)) }} Commission &nbsp;
                {{ $mark(in_array('bonus', $reqTypes, true)) }} Bonus &nbsp;
                {{ $mark(in_array('allowance', $reqTypes, true)) }} Allowance<br>
                <b>{{ $mark(in_array('budget_request', $reqTypes, true)) }} ស្នើសុំថវិកា (Budget)</b> &nbsp;
                {{ $mark(in_array('cash_advance', $reqTypes, true)) }} ខ្ចីបុរេប្រទាន &nbsp;
                {{ $mark(in_array('reimbursement', $reqTypes, true)) }} ទូទាត់ចំណាយ &nbsp;
                {{ $mark(in_array('other_benefit', $reqTypes, true) || filled($staffRequest->other_request_type)) }} ផ្សេងៗ៖ {{ $val($staffRequest->other_request_type, '________') }}
            </td>
        </tr>
        <tr><td colspan="3" class="sec-head">៣. ព័ត៌មានលម្អិត មូលហេតុ និងថវិកាស្នើសុំ</td></tr>
        @if($hasPayrollData)
            <tr>
                <td>ខែ/រយៈពេល៖ {{ $val($staffRequest->period_label) }}</td>
                <td>បានទទួល៖ ${{ $money($staffRequest->received_amount) }}</td>
                <td>ស្នើសុំ៖ ${{ $money($staffRequest->requested_amount) }} | ខ្វះ៖ ${{ $money($staffRequest->shortage_amount) }}</td>
            </tr>
        @endif
        @if($hasBudgetData)
            <tr>
                <td colspan="3">
                    <b>មូលហេតុថវិកា៖</b>
                    @foreach(StaffRequest::BUDGET_REASONS as $brKey => $brLabel)
                        {{ $mark(in_array($brKey, $budgetReasons, true)) }} {{ $brLabel }} &nbsp;
                    @endforeach
                    @if(filled($staffRequest->other_budget_reason)) ({{ $staffRequest->other_budget_reason }}) @endif
                    <br>
                    ថ្ងៃត្រូវការ៖ {{ $dateStr($staffRequest->budget_needed_date) }} |
                    វិធីទទួល៖ {{ $mark(($staffRequest->payout_method ?? '') === 'cash') }} សាច់ប្រាក់ {{ $mark(($staffRequest->payout_method ?? '') === 'bank_transfer') }} ផ្ទេរធនាគារ |
                    <b>សរុបថវិកាស្នើសុំ៖ ${{ $money($staffRequest->budget_total_amount) }}</b>
                    @if(!empty($budgetItems))
                        <table class="budget-table">
                            <thead>
                                <tr>
                                    <th style="width:6%">#</th>
                                    <th style="width:54%">បរិយាយមុខទំនិញ / មូលហេតុចំណាយ</th>
                                    <th style="width:12%">ចំនួន</th>
                                    <th style="width:14%">តម្លៃរាយ ($)</th>
                                    <th style="width:14%">សរុប ($)</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($budgetItems as $idx => $bRow)
                                    <tr>
                                        <td style="text-align:center">{{ $idx + 1 }}</td>
                                        <td>{{ $bRow['description'] ?? '' }}</td>
                                        <td style="text-align:center">{{ $bRow['qty'] ?? '' }}</td>
                                        <td style="text-align:right">{{ isset($bRow['unit_price']) && $bRow['unit_price'] !== '' ? number_format((float)$bRow['unit_price'], 2) : '' }}</td>
                                        <td style="text-align:right">{{ isset($bRow['total']) && $bRow['total'] !== '' ? number_format((float)$bRow['total'], 2) : '' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @endif
                </td>
            </tr>
        @endif
        <tr>
            <td colspan="3">
                <b>មូលហេតុ / ការពន្យល់៖</b> {{ $val($staffRequest->reason_explanation) }}
                @if(filled($staffRequest->additional_info))
                    <br>បន្ថែម៖ {{ $staffRequest->additional_info }}
                @endif
            </td>
        </tr>
        <tr><td colspan="3" class="sec-head">៤. ឯកសារភ្ជាប់ និងការបញ្ជាក់របស់អ្នកស្នើសុំ</td></tr>
        <tr>
            <td colspan="3">
                {{ $mark(in_array('payroll_report', $attachTypes, true)) }} របាយការណ៍ប្រាក់ខែ &nbsp;
                {{ $mark(in_array('attendance', $attachTypes, true)) }} វត្តមាន &nbsp;
                {{ $mark(in_array('ot', $attachTypes, true)) }} OT &nbsp;
                {{ $mark(in_array('commission', $attachTypes, true)) }} Commission &nbsp;
                {{ $mark(in_array('quotation', $attachTypes, true)) }} សម្រង់តម្លៃ &nbsp;
                {{ $mark(in_array('invoice_receipt', $attachTypes, true)) }} វិក្កយបត្រ/បង្កាន់ដៃ &nbsp;
                {{ $mark(in_array('other', $attachTypes, true)) }} ផ្សេងៗ៖ {{ $val($staffRequest->other_attachment_type, '_______') }}
            </td>
        </tr>
        <tr>
            <td>ខ្ញុំសូមបញ្ជាក់ថា ព័ត៌មានខាងលើពិតប្រាកដត្រឹមត្រូវ។</td>
            <td>ហត្ថលេខាអ្នកស្នើសុំ៖ {{ $val($staffRequest->requester_signature) }}</td>
            <td>កាលបរិច្ឆេទ៖ {{ $dateStr($staffRequest->requester_signed_at) }}</td>
        </tr>
        <tr><td colspan="3" class="sec-head">៥. ការពិនិត្យរបស់ប្រធានផ្នែក</td></tr>
        <tr>
            <td>{{ $mark($staffRequest->dept_head_status === 'agreed') }} ឯកភាព {{ $mark($staffRequest->dept_head_status === 'disagreed') }} មិនឯកភាព {{ $mark($staffRequest->dept_head_status === 'need_more_info') }} ព័ត៌មានបន្ថែម</td>
            <td colspan="2">មតិយោបល់៖ {{ $val($staffRequest->dept_head_comment) }}</td>
        </tr>
        <tr>
            <td>ឈ្មោះ៖ {{ $val($staffRequest->dept_head_reviewer_name) }}</td>
            <td>ហត្ថលេខា៖ {{ $val($staffRequest->dept_head_signature) }}</td>
            <td>កាលបរិច្ឆេទ៖ {{ $dateStr($staffRequest->dept_head_signed_at) }}</td>
        </tr>
        <tr><td colspan="3" class="sec-head">៦. ការផ្ទៀងផ្ទាត់របស់រដ្ឋបាល / HR និងគណនេយ្យ</td></tr>
        <tr>
            <td colspan="2">
                {{ $mark($staffRequest->hr_verify_status === 'valid') }} ត្រឹមត្រូវ &nbsp;
                {{ $mark($staffRequest->hr_verify_status === 'error_found') }} រកឃើញកំហុស &nbsp;
                {{ $mark($staffRequest->hr_verify_status === 'insufficient_proof') }} ភស្តុតាងមិនគ្រប់ &nbsp;
                {{ $mark($staffRequest->hr_verify_status === 'need_further_check') }} ពិនិត្យបន្ថែម
            </td>
            <td>ទឹកប្រាក់ផ្ទៀងផ្ទាត់៖ ${{ $money($staffRequest->adjusted_amount) }}</td>
        </tr>
        <tr>
            <td>អ្នកផ្ទៀងផ្ទាត់៖ {{ $val($staffRequest->hr_verifier_name) }}</td>
            <td>ហត្ថលេខា៖ {{ $val($staffRequest->hr_verifier_signature) }}</td>
            <td>ថ្ងៃទី៖ {{ $dateStr($staffRequest->hr_verified_at) }} | {{ $val($staffRequest->hr_verify_result, '______') }}</td>
        </tr>
        <tr><td colspan="3" class="sec-head">៧. ការសម្រេច និងអនុម័ត</td></tr>
        <tr>
            <td colspan="2">
                {{ $mark($staffRequest->approval_status === 'approved') }} អនុម័ត &nbsp;
                {{ $mark($staffRequest->approval_status === 'partial_approved') }} អនុម័តមួយផ្នែក &nbsp;
                {{ $mark($staffRequest->approval_status === 'rejected') }} មិនអនុម័ត &nbsp;
                {{ $mark($staffRequest->approval_status === 'waiting_review') }} រង់ចាំ
            </td>
            <td><b>ទឹកប្រាក់អនុម័ត៖ ${{ $money($staffRequest->approved_amount) }}</b></td>
        </tr>
        <tr>
            <td>អ្នកអនុម័ត៖ {{ $val($staffRequest->approver_name) }} ({{ $val($staffRequest->approver_position, '____') }})</td>
            <td>ហត្ថលេខា៖ {{ $val($staffRequest->approver_signature) }}</td>
            <td>លក្ខខណ្ឌ៖ {{ $val($staffRequest->approval_reason, '____________') }}</td>
        </tr>
        <tr><td colspan="3" class="sec-head">៨. ការអនុវត្ត ការបើកថវិកា និងបិទសំណើ</td></tr>
        <tr>
            <td colspan="2">
                {{ $mark(in_array('adjusted_in_system', $execActions, true)) }} កែតម្រូវប្រព័ន្ធ &nbsp;
                {{ $mark(in_array('paid_disbursed', $execActions, true)) }} បានទូទាត់/បើកថវិកា &nbsp;
                {{ $mark(in_array('settlement_required', $execActions, true)) }} ទូទាត់វិក្កយបត្រសង &nbsp;
                {{ $mark(in_array('notified', $execActions, true)) }} ជូនដំណឹង
            </td>
            <td>ថ្ងៃអនុវត្ត៖ {{ $dateStr($staffRequest->executed_at) }}</td>
        </tr>
        <tr>
            <td>លេខប្រតិបត្តិការ៖ {{ $val($staffRequest->transaction_reference) }}</td>
            <td>អ្នកទទួល៖ {{ $val($staffRequest->payee_name) }} | ហត្ថលេខា៖ {{ $val($staffRequest->payee_signature, '____') }}</td>
            <td><b>{{ $mark($staffRequest->status === 'completed') }} COMPLETED {{ $mark($staffRequest->status === 'pending') }} PENDING {{ $mark($staffRequest->status === 'rejected') }} REJECTED</b></td>
        </tr>
    </table>
    <div style="text-align:center; font-size: 8pt; color:#64748b; margin-top: 5pt;">
        ឯកសារផ្លូវការរបស់ក្រុមហ៊ុន • ត្រូវរក្សាទុកក្នុងសំណុំឯកសារ HR / Administration &amp; Finance
    </div>
</div>
</body>
</html>
