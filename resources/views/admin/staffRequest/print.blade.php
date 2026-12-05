@php
    use App\Models\StaffRequest;
    $reqTypes = (array) ($staffRequest->request_types ?? []);
    $budgetReasons = (array) ($staffRequest->budget_reasons ?? []);
    $budgetItems = (array) ($staffRequest->budget_items ?? []);
    $attachTypes = (array) ($staffRequest->attachment_types ?? []);
    $execActions = (array) ($staffRequest->execution_actions ?? []);
    $mark = fn (bool $checked) => $checked ? '☑' : '☐';
    $val = fn ($v, string $fallback = '________________') => (! $isBlank && filled($v)) ? $v : $fallback;
    $money = fn ($v) => (! $isBlank && $v !== null && $v !== '') ? number_format((float)$v, 2) : '__________';
    $dateStr = fn ($d) => (! $isBlank && $d) ? \Illuminate\Support\Carbon::parse($d)->format('d/m/Y') : '__ / __ / ____';
    $hasPayrollData = $isBlank || $staffRequest->period_label || $staffRequest->received_amount || $staffRequest->requested_amount || $staffRequest->shortage_amount;
    $hasBudgetData = $isBlank || $staffRequest->hasBudgetRequest();
@endphp
<!DOCTYPE html>
<html lang="km">
<head>
    <meta charset="UTF-8">
    <title>{{ $isBlank ? 'Blank Staff & Budget Request Form' : $staffRequest->request_number }}</title>
    <style>
        @page { size: A4 portrait; margin: 8mm 10mm; }
        * { box-sizing: border-box; }
        body {
            font-family: "Khmer OS Siemreap", "Noto Sans Khmer", "Battambang", Arial, sans-serif;
            background: #eef2f6;
            color: #0f172a;
            margin: 0;
            padding: 14px;
            font-size: 10.5px;
            line-height: 1.38;
        }
        .toolbar {
            max-width: 210mm;
            margin: 0 auto 10px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            background: #ffffff;
            padding: 8px 14px;
            border-radius: 8px;
            box-shadow: 0 1px 4px rgba(0,0,0,0.08);
        }
        .btn {
            padding: 6px 13px;
            border-radius: 6px;
            border: 1px solid #cbd5e1;
            background: #ffffff;
            cursor: pointer;
            text-decoration: none;
            color: #0f172a;
            font-size: 12px;
            font-weight: 600;
        }
        .btn-primary { background: #0f172a; color: #ffffff; border-color: #0f172a; }
        .sheet {
            width: 210mm;
            min-height: 292mm;
            margin: 0 auto;
            background: #ffffff;
            padding: 8mm 10mm;
            box-shadow: 0 4px 18px rgba(15, 23, 42, 0.08);
        }
        .doc-top {
            display: flex;
            justify-content: space-between;
            align-items: flex-end;
            border-bottom: 2px solid #0f172a;
            padding-bottom: 5px;
            margin-bottom: 6px;
        }
        .brand { font-size: 14px; font-weight: 800; letter-spacing: 0.4px; }
        .title-km { font-size: 13px; font-weight: 700; margin-top: 1px; }
        .title-en { font-size: 9.5px; color: #475569; font-weight: 600; }
        .req-badge {
            text-align: right;
            font-size: 10px;
            border: 1px solid #0f172a;
            padding: 4px 8px;
            border-radius: 4px;
            background: #f8fafc;
        }
        table.main-form {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
        }
        table.main-form td, table.main-form th {
            border: 1px solid #475569;
            padding: 3.5px 6px;
            vertical-align: middle;
            word-wrap: break-word;
        }
        .sec-head {
            background: #f1f5f9 !important;
            font-weight: 700;
            font-size: 11px;
            color: #0f172a;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        table.budget-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 3px;
        }
        table.budget-table th, table.budget-table td {
            border: 1px solid #94a3b8;
            padding: 2.5px 5px;
            font-size: 10px;
        }
        table.budget-table th {
            background: #f8fafc !important;
            text-align: center;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        .chk { margin-right: 9px; display: inline-block; }
        .footer-note {
            text-align: center;
            font-size: 9.5px;
            color: #64748b;
            margin-top: 5px;
        }
        @media print {
            body { background: #fff; padding: 0; }
            .toolbar { display: none !important; }
            .sheet { width: 100%; min-height: auto; box-shadow: none; padding: 0; margin: 0; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <strong>{{ $isBlank ? 'ទម្រង់ទទេ A4 (Blank Printable Form)' : $staffRequest->request_number }}</strong>
        <div style="display:flex; gap:8px;">
            <button type="button" class="btn btn-primary" onclick="window.print()">🖨️ Print / Save PDF</button>
            @if(! $isBlank)
                <a href="{{ route('admin.staff-requests.word', $staffRequest->id) }}" class="btn">📄 Word (.doc)</a>
                <a href="{{ route('admin.staff-requests.show', $staffRequest->id) }}" class="btn">← ត្រឡប់ក្រោយ</a>
            @endif
        </div>
    </div>

    <div class="sheet">
        <div class="doc-top">
            <div>
                <div class="brand">KNEAYRNG / KY STORE</div>
                <div class="title-km">បែបបទស្នើសុំ និងដោះស្រាយសំណើបុគ្គលិក / ស្នើសុំថវិកា</div>
                <div class="title-en">STAFF REQUEST, BUDGET REQUEST &amp; ADMINISTRATIVE APPROVAL FORM</div>
            </div>
            <div class="req-badge">
                <div><b>លេខសំណើ៖</b> {{ $isBlank ? 'HR-REQ-_________' : $staffRequest->request_number }}</div>
                <div><b>ថ្ងៃទី៖</b> {{ $dateStr($staffRequest->request_date ?? null) }} | <b>សាខា៖</b> {{ $val($staffRequest->location_name ?: $staffRequest->branch?->name, '________') }}</div>
            </div>
        </div>

        <table class="main-form">
            <colgroup><col style="width:34%"><col style="width:33%"><col style="width:33%"></colgroup>

            <tr><td colspan="3" class="sec-head">១. ព័ត៌មានអ្នកស្នើសុំ / បុគ្គលិក</td></tr>
            <tr>
                <td>ឈ្មោះ៖ <b>{{ $val($staffRequest->employee_name) }}</b></td>
                <td>អត្តលេខ៖ {{ $val($staffRequest->employee_code) }}</td>
                <td>តួនាទី៖ {{ $val($staffRequest->position_name) }}</td>
            </tr>
            <tr>
                <td>ផ្នែក៖ {{ $val($staffRequest->department_name ?: $staffRequest->department?->dept_name) }}</td>
                <td>ប្រធានផ្នែក៖ {{ $val($staffRequest->dept_head_name) }}</td>
                <td>ទូរស័ព្ទ៖ {{ $val($staffRequest->phone) }}</td>
            </tr>

            <tr><td colspan="3" class="sec-head">២. ប្រភេទសំណើ (គូស ✓ ក្នុងប្រអប់ដែលពាក់ព័ន្ធ)</td></tr>
            <tr>
                <td colspan="3">
                    <div>
                        <span class="chk">{{ $mark(in_array('salary_adjustment', $reqTypes, true)) }} កែតម្រូវប្រាក់ខែ</span>
                        <span class="chk">{{ $mark(in_array('salary_shortage', $reqTypes, true)) }} ប្រាក់ខែបើកខ្វះ</span>
                        <span class="chk">{{ $mark(in_array('ot', $reqTypes, true)) }} OT</span>
                        <span class="chk">{{ $mark(in_array('commission', $reqTypes, true)) }} Commission</span>
                        <span class="chk">{{ $mark(in_array('bonus', $reqTypes, true)) }} Bonus</span>
                        <span class="chk">{{ $mark(in_array('allowance', $reqTypes, true)) }} Allowance</span>
                    </div>
                    <div style="border-top: 1px dashed #cbd5e1; padding-top: 2px; margin-top: 2px;">
                        <span class="chk"><b>{{ $mark(in_array('budget_request', $reqTypes, true)) }} ស្នើសុំថវិកា (Budget)</b></span>
                        <span class="chk">{{ $mark(in_array('cash_advance', $reqTypes, true)) }} ខ្ចីបុរេប្រទាន</span>
                        <span class="chk">{{ $mark(in_array('reimbursement', $reqTypes, true)) }} ទូទាត់ចំណាយ</span>
                        <span class="chk">{{ $mark(in_array('other_benefit', $reqTypes, true) || filled($staffRequest->other_request_type)) }} ផ្សេងៗ៖ {{ $val($staffRequest->other_request_type, '__________') }}</span>
                    </div>
                </td>
            </tr>

            <tr><td colspan="3" class="sec-head">៣. ព័ត៌មានលម្អិត មូលហេតុ និងថវិកាស្នើសុំ</td></tr>
            @if($hasPayrollData)
                <tr>
                    <td>ខែ/រយៈពេល៖ {{ $val($staffRequest->period_label) }}</td>
                    <td>បានទទួល៖ ${{ $money($staffRequest->received_amount ?? null) }}</td>
                    <td>ស្នើសុំ៖ ${{ $money($staffRequest->requested_amount ?? null) }} | ខ្វះ៖ ${{ $money($staffRequest->shortage_amount ?? null) }}</td>
                </tr>
            @endif
            @if($hasBudgetData)
                <tr>
                    <td colspan="3">
                        <div>
                            <b>មូលហេតុថវិកា៖</b>
                            @foreach(StaffRequest::BUDGET_REASONS as $brKey => $brLabel)
                                <span class="chk">{{ $mark(in_array($brKey, $budgetReasons, true)) }} {{ $brLabel }}</span>
                            @endforeach
                            @if(filled($staffRequest->other_budget_reason)) ({{ $staffRequest->other_budget_reason }}) @endif
                        </div>
                        <div style="margin-top:2px;">
                            <span style="margin-right:14px;">ថ្ងៃត្រូវការ៖ {{ $dateStr($staffRequest->budget_needed_date ?? null) }}</span>
                            <span style="margin-right:14px;">វិធីទទួល៖ {{ $mark(($staffRequest->payout_method ?? '') === 'cash') }} សាច់ប្រាក់ {{ $mark(($staffRequest->payout_method ?? '') === 'bank_transfer') }} ផ្ទេរធនាគារ</span>
                            <span><b>សរុបថវិកាស្នើសុំ៖ ${{ $money($staffRequest->budget_total_amount ?? null) }}</b></span>
                        </div>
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
                                @if($isBlank || empty($budgetItems))
                                    @for($i = 1; $i <= 3; $i++)
                                        <tr><td style="text-align:center">{{ $i }}</td><td>&nbsp;</td><td></td><td></td><td></td></tr>
                                    @endfor
                                @else
                                    @foreach($budgetItems as $idx => $bRow)
                                        <tr>
                                            <td style="text-align:center">{{ $idx + 1 }}</td>
                                            <td>{{ $bRow['description'] ?? '' }}</td>
                                            <td style="text-align:center">{{ $bRow['qty'] ?? '' }}</td>
                                            <td style="text-align:right">{{ isset($bRow['unit_price']) && $bRow['unit_price'] !== '' ? number_format((float)$bRow['unit_price'], 2) : '' }}</td>
                                            <td style="text-align:right; font-weight:600">{{ isset($bRow['total']) && $bRow['total'] !== '' ? number_format((float)$bRow['total'], 2) : '' }}</td>
                                        </tr>
                                    @endforeach
                                @endif
                            </tbody>
                        </table>
                    </td>
                </tr>
            @endif
            <tr>
                <td colspan="3">
                    <b>មូលហេតុ / ការពន្យល់៖</b> {{ $val($staffRequest->reason_explanation, '__________________________________________________________________________') }}
                    @if($isBlank || filled($staffRequest->additional_info))
                        <br><span style="color:#475569;">បន្ថែម៖ {{ $val($staffRequest->additional_info, '_____________________________________________________________________________') }}</span>
                    @endif
                </td>
            </tr>

            <tr><td colspan="3" class="sec-head">៤. ឯកសារភ្ជាប់ និងការបញ្ជាក់របស់អ្នកស្នើសុំ</td></tr>
            <tr>
                <td colspan="3">
                    <span class="chk">{{ $mark(in_array('payroll_report', $attachTypes, true)) }} របាយការណ៍ប្រាក់ខែ</span>
                    <span class="chk">{{ $mark(in_array('attendance', $attachTypes, true)) }} វត្តមាន</span>
                    <span class="chk">{{ $mark(in_array('ot', $attachTypes, true)) }} OT</span>
                    <span class="chk">{{ $mark(in_array('commission', $attachTypes, true)) }} Commission</span>
                    <span class="chk">{{ $mark(in_array('quotation', $attachTypes, true)) }} សម្រង់តម្លៃ</span>
                    <span class="chk">{{ $mark(in_array('invoice_receipt', $attachTypes, true)) }} វិក្កយបត្រ/បង្កាន់ដៃ</span>
                    <span class="chk">{{ $mark(in_array('other', $attachTypes, true)) }} ផ្សេងៗ៖ {{ $val($staffRequest->other_attachment_type, '_______') }}</span>
                </td>
            </tr>
            <tr>
                <td>ខ្ញុំសូមបញ្ជាក់ថា ព័ត៌មានខាងលើពិតប្រាកដត្រឹមត្រូវ។</td>
                <td>ហត្ថលេខាអ្នកស្នើសុំ៖ {{ $val($staffRequest->requester_signature) }}</td>
                <td>កាលបរិច្ឆេទ៖ {{ $dateStr($staffRequest->requester_signed_at ?? null) }}</td>
            </tr>

            <tr><td colspan="3" class="sec-head">៥. ការពិនិត្យរបស់ប្រធានផ្នែក</td></tr>
            <tr>
                <td>
                    {{ $mark(($staffRequest->dept_head_status ?? '') === 'agreed') }} ឯកភាព
                    {{ $mark(($staffRequest->dept_head_status ?? '') === 'disagreed') }} មិនឯកភាព
                    {{ $mark(($staffRequest->dept_head_status ?? '') === 'need_more_info') }} ព័ត៌មានបន្ថែម
                </td>
                <td colspan="2">មតិយោបល់៖ {{ $val($staffRequest->dept_head_comment, '__________________________________________') }}</td>
            </tr>
            <tr>
                <td>ឈ្មោះ៖ {{ $val($staffRequest->dept_head_reviewer_name) }}</td>
                <td>ហត្ថលេខា៖ {{ $val($staffRequest->dept_head_signature) }}</td>
                <td>កាលបរិច្ឆេទ៖ {{ $dateStr($staffRequest->dept_head_signed_at ?? null) }}</td>
            </tr>

            <tr><td colspan="3" class="sec-head">៦. ការផ្ទៀងផ្ទាត់របស់រដ្ឋបាល / HR និងគណនេយ្យ</td></tr>
            <tr>
                <td colspan="2">
                    <span class="chk">{{ $mark(($staffRequest->hr_verify_status ?? '') === 'valid') }} ត្រឹមត្រូវ</span>
                    <span class="chk">{{ $mark(($staffRequest->hr_verify_status ?? '') === 'error_found') }} រកឃើញកំហុស</span>
                    <span class="chk">{{ $mark(($staffRequest->hr_verify_status ?? '') === 'insufficient_proof') }} ភស្តុតាងមិនគ្រប់</span>
                    <span class="chk">{{ $mark(($staffRequest->hr_verify_status ?? '') === 'need_further_check') }} ពិនិត្យបន្ថែម</span>
                </td>
                <td>ទឹកប្រាក់ផ្ទៀងផ្ទាត់៖ ${{ $money($staffRequest->adjusted_amount ?? null) }}</td>
            </tr>
            <tr>
                <td>អ្នកផ្ទៀងផ្ទាត់៖ {{ $val($staffRequest->hr_verifier_name) }}</td>
                <td>ហត្ថលេខា៖ {{ $val($staffRequest->hr_verifier_signature) }}</td>
                <td>ថ្ងៃទី៖ {{ $dateStr($staffRequest->hr_verified_at ?? null) }} | {{ $val($staffRequest->hr_verify_result, '____________') }}</td>
            </tr>

            <tr><td colspan="3" class="sec-head">៧. ការសម្រេច និងអនុម័ត</td></tr>
            <tr>
                <td colspan="2">
                    <span class="chk">{{ $mark(($staffRequest->approval_status ?? '') === 'approved') }} អនុម័ត</span>
                    <span class="chk">{{ $mark(($staffRequest->approval_status ?? '') === 'partial_approved') }} អនុម័តមួយផ្នែក</span>
                    <span class="chk">{{ $mark(($staffRequest->approval_status ?? '') === 'rejected') }} មិនអនុម័ត</span>
                    <span class="chk">{{ $mark(($staffRequest->approval_status ?? '') === 'waiting_review') }} រង់ចាំ</span>
                </td>
                <td><b>ទឹកប្រាក់អនុម័ត៖ ${{ $money($staffRequest->approved_amount ?? null) }}</b></td>
            </tr>
            <tr>
                <td>អ្នកអនុម័ត៖ {{ $val($staffRequest->approver_name) }} ({{ $val($staffRequest->approver_position, '____') }})</td>
                <td>ហត្ថលេខា៖ {{ $val($staffRequest->approver_signature) }}</td>
                <td>លក្ខខណ្ឌ៖ {{ $val($staffRequest->approval_reason, '________________') }}</td>
            </tr>

            <tr><td colspan="3" class="sec-head">៨. ការអនុវត្ត ការបើកថវិកា និងបិទសំណើ</td></tr>
            <tr>
                <td colspan="2">
                    <span class="chk">{{ $mark(in_array('adjusted_in_system', $execActions, true)) }} កែតម្រូវប្រព័ន្ធ</span>
                    <span class="chk">{{ $mark(in_array('paid_disbursed', $execActions, true)) }} បានទូទាត់/បើកថវិកា</span>
                    <span class="chk">{{ $mark(in_array('settlement_required', $execActions, true)) }} ទូទាត់វិក្កយបត្រសង</span>
                    <span class="chk">{{ $mark(in_array('notified', $execActions, true)) }} ជូនដំណឹង</span>
                </td>
                <td>ថ្ងៃអនុវត្ត៖ {{ $dateStr($staffRequest->executed_at ?? null) }}</td>
            </tr>
            <tr>
                <td>លេខប្រតិបត្តិការ៖ {{ $val($staffRequest->transaction_reference) }}</td>
                <td>អ្នកទទួល៖ {{ $val($staffRequest->payee_name) }} | ហត្ថលេខា៖ {{ $val($staffRequest->payee_signature, '______') }}</td>
                <td><b>{{ $mark(($staffRequest->status ?? '') === 'completed') }} COMPLETED {{ $mark(($staffRequest->status ?? '') === 'pending') }} PENDING {{ $mark(($staffRequest->status ?? '') === 'rejected') }} REJECTED</b></td>
            </tr>
        </table>

        <div class="footer-note">
            ឯកសារផ្លូវការរបស់ក្រុមហ៊ុន • ត្រូវរក្សាទុកក្នុងសំណុំឯកសារ HR / Administration &amp; Finance
        </div>
    </div>
</body>
</html>
