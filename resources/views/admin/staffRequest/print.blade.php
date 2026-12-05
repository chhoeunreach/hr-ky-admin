@php
    use App\Models\StaffRequest;
    $reqTypes = (array) ($staffRequest->request_types ?? []);
    $budgetReasons = (array) ($staffRequest->budget_reasons ?? []);
    $budgetItems = (array) ($staffRequest->budget_items ?? []);
    $attachTypes = (array) ($staffRequest->attachment_types ?? []);
    $execActions = (array) ($staffRequest->execution_actions ?? []);
    $mark = fn (bool $checked) => $checked ? '☑' : '☐';
    $val = fn ($v, string $fallback = '________________') => (! $isBlank && filled($v)) ? $v : $fallback;
    $money = fn ($v) => (! $isBlank && $v !== null && $v !== '') ? number_format((float)$v, 2) : '____________';
    $dateStr = fn ($d) => (! $isBlank && $d) ? \Illuminate\Support\Carbon::parse($d)->format('d / m / Y') : '____ / ____ / ______';
@endphp
<!DOCTYPE html>
<html lang="km">
<head>
    <meta charset="UTF-8">
    <title>{{ $isBlank ? 'Blank Staff & Budget Request Form' : $staffRequest->request_number }}</title>
    <style>
        @page { size: A4 portrait; margin: 10mm 12mm; }
        * { box-sizing: border-box; }
        body {
            font-family: "Khmer OS Siemreap", "Noto Sans Khmer", "Battambang", Arial, sans-serif;
            background: #f1f5f9;
            color: #111827;
            margin: 0;
            padding: 16px;
            font-size: 11.5px;
            line-height: 1.45;
        }
        .toolbar {
            max-width: 210mm;
            margin: 0 auto 12px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            background: #ffffff;
            padding: 10px 14px;
            border-radius: 8px;
            box-shadow: 0 1px 4px rgba(0,0,0,0.08);
        }
        .btn {
            padding: 6px 14px;
            border-radius: 6px;
            border: 1px solid #cbd5e1;
            background: #ffffff;
            cursor: pointer;
            text-decoration: none;
            color: #111827;
            font-size: 12px;
            font-weight: 600;
        }
        .btn-primary {
            background: #0b5fff;
            color: #ffffff;
            border-color: #0b5fff;
        }
        .sheet {
            width: 210mm;
            min-height: 297mm;
            margin: 0 auto;
            background: #ffffff;
            padding: 10mm 12mm;
            box-shadow: 0 4px 16px rgba(0,0,0,0.08);
        }
        .doc-header {
            text-align: center;
            border-bottom: 2px solid #111827;
            padding-bottom: 6px;
            margin-bottom: 8px;
        }
        .doc-header h1 { font-size: 15px; margin: 0; font-weight: 800; }
        .doc-header h2 { font-size: 13.5px; margin: 2px 0; font-weight: 700; }
        .doc-header p { font-size: 10.5px; margin: 0; color: #374151; font-weight: 600; }
        table.main-form {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
        }
        table.main-form td, table.main-form th {
            border: 1px solid #374151;
            padding: 4px 6px;
            vertical-align: middle;
            word-wrap: break-word;
        }
        .sec-head {
            background: #f3f4f6 !important;
            font-weight: 700;
            font-size: 12px;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        .sub-head {
            background: #f9fafb !important;
            font-weight: 600;
            font-size: 11px;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        table.budget-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 4px;
        }
        table.budget-table th, table.budget-table td {
            border: 1px solid #9ca3af;
            padding: 3px 5px;
            font-size: 11px;
        }
        table.budget-table th {
            background: #f3f4f6 !important;
            text-align: center;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        .chk { margin-right: 10px; display: inline-block; }
        .footer-note {
            text-align: center;
            font-size: 10px;
            color: #4b5563;
            margin-top: 6px;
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
        <div>
            <strong>{{ $isBlank ? 'ទម្រង់ទទេ (Blank Printable A4 Form)' : $staffRequest->request_number }}</strong>
        </div>
        <div style="display:flex; gap:8px;">
            <button type="button" class="btn btn-primary" onclick="window.print()">🖨️ Print / Save PDF</button>
            @if(! $isBlank)
                <a href="{{ route('admin.staff-requests.word', $staffRequest->id) }}" class="btn">📄 Word (.doc)</a>
                <a href="{{ route('admin.staff-requests.show', $staffRequest->id) }}" class="btn">← ត្រឡប់ក្រោយ</a>
            @endif
        </div>
    </div>

    <div class="sheet">
        <div class="doc-header">
            <h1>KNEAYRNG / KY STORE</h1>
            <h2>បែបបទស្នើសុំ និងដោះស្រាយសំណើបុគ្គលិក / ស្នើសុំថវិកា</h2>
            <p>STAFF REQUEST, BUDGET REQUEST &amp; ADMINISTRATIVE APPROVAL FORM</p>
        </div>

        <table class="main-form">
            <colgroup>
                <col style="width:34%">
                <col style="width:33%">
                <col style="width:33%">
            </colgroup>
            <tr>
                <td><b>លេខសំណើ៖</b> {{ $isBlank ? 'HR-REQ-____________' : $staffRequest->request_number }}</td>
                <td><b>កាលបរិច្ឆេទ៖</b> {{ $dateStr($staffRequest->request_date ?? null) }}</td>
                <td><b>ទីតាំង/សាខា៖</b> {{ $val($staffRequest->location_name ?: $staffRequest->branch?->name) }}</td>
            </tr>

            <tr><td colspan="3" class="sec-head">១. ព័ត៌មានអ្នកស្នើសុំ / បុគ្គលិក</td></tr>
            <tr>
                <td>ឈ្មោះ៖ {{ $val($staffRequest->employee_name) }}</td>
                <td>អត្តលេខ៖ {{ $val($staffRequest->employee_code) }}</td>
                <td>តួនាទី៖ {{ $val($staffRequest->position_name) }}</td>
            </tr>
            <tr>
                <td>ផ្នែក៖ {{ $val($staffRequest->department_name ?: $staffRequest->department?->dept_name) }}</td>
                <td>ប្រធានផ្នែក៖ {{ $val($staffRequest->dept_head_name) }}</td>
                <td>ទូរស័ព្ទ៖ {{ $val($staffRequest->phone) }}</td>
            </tr>

            <tr><td colspan="3" class="sec-head">២. ប្រភេទសំណើ (សូមគូស ✓ ក្នុងប្រអប់ដែលពាក់ព័ន្ធ)</td></tr>
            <tr>
                <td colspan="3">
                    <div style="margin-bottom: 3px;">
                        <span class="chk">{{ $mark(in_array('salary_adjustment', $reqTypes, true)) }} កែតម្រូវប្រាក់ខែ</span>
                        <span class="chk">{{ $mark(in_array('salary_shortage', $reqTypes, true)) }} ប្រាក់ខែបើកខ្វះ</span>
                        <span class="chk">{{ $mark(in_array('ot', $reqTypes, true)) }} OT</span>
                        <span class="chk">{{ $mark(in_array('commission', $reqTypes, true)) }} Commission</span>
                        <span class="chk">{{ $mark(in_array('bonus', $reqTypes, true)) }} Bonus</span>
                        <span class="chk">{{ $mark(in_array('allowance', $reqTypes, true)) }} Allowance</span>
                    </div>
                    <div style="border-top: 1px dashed #d1d5db; padding-top: 3px;">
                        <span class="chk"><b>{{ $mark(in_array('budget_request', $reqTypes, true)) }} ស្នើសុំថវិកា (Budget / Fund Request)</b></span>
                        <span class="chk">{{ $mark(in_array('cash_advance', $reqTypes, true)) }} ខ្ចីបុរេប្រទាន (Cash Advance)</span>
                        <span class="chk">{{ $mark(in_array('reimbursement', $reqTypes, true)) }} ទូទាត់ចំណាយ</span>
                        <span class="chk">{{ $mark(in_array('other_benefit', $reqTypes, true) || filled($staffRequest->other_request_type)) }} ផ្សេងៗ៖ {{ $val($staffRequest->other_request_type, '____________') }}</span>
                    </div>
                </td>
            </tr>

            <tr><td colspan="3" class="sec-head">៣. ព័ត៌មានលម្អិត និងមូលហេតុនៃសំណើ</td></tr>
            <tr><td colspan="3" class="sub-head">៣.១ សំណើពាក់ព័ន្ធប្រាក់ខែ / អត្ថប្រយោជន៍ (បើមាន)</td></tr>
            <tr>
                <td>ខែ/រយៈពេល៖ {{ $val($staffRequest->period_label) }}</td>
                <td>បានទទួល៖ ${{ $money($staffRequest->received_amount ?? null) }}</td>
                <td>ស្នើសុំ៖ ${{ $money($staffRequest->requested_amount ?? null) }} | ខ្វះ៖ ${{ $money($staffRequest->shortage_amount ?? null) }}</td>
            </tr>

            <tr><td colspan="3" class="sub-head">៣.២ សំណើសុំថវិកា / ចំណាយក្រោមហេតុផលផ្សេងៗ (បើមាន)</td></tr>
            <tr>
                <td colspan="3">
                    <div style="margin-bottom:3px;">
                        <b>មូលហេតុស្នើសុំថវិកា៖</b>
                        @foreach(StaffRequest::BUDGET_REASONS as $brKey => $brLabel)
                            <span class="chk">{{ $mark(in_array($brKey, $budgetReasons, true)) }} {{ $brLabel }}</span>
                        @endforeach
                        @if(filled($staffRequest->other_budget_reason))
                            <span>({{ $staffRequest->other_budget_reason }})</span>
                        @endif
                    </div>
                    <div style="border-top: 1px dashed #d1d5db; padding-top: 3px;">
                        <span style="margin-right:18px;">ថ្ងៃត្រូវការប្រើ៖ {{ $dateStr($staffRequest->budget_needed_date ?? null) }}</span>
                        <span style="margin-right:18px;">វិធីទទួល៖ {{ $mark(($staffRequest->payout_method ?? '') === 'cash') }} សាច់ប្រាក់ &nbsp; {{ $mark(($staffRequest->payout_method ?? '') === 'bank_transfer') }} ផ្ទេរធនាគារ</span>
                        <span><b>ថវិកាស្នើសុំសរុប៖ ${{ $money($staffRequest->budget_total_amount ?? null) }}</b></span>
                    </div>

                    <table class="budget-table">
                        <thead>
                            <tr>
                                <th style="width:7%">ល.រ</th>
                                <th style="width:53%">បរិយាយមុខទំនិញ / សេវាកម្ម / មូលហេតុចំណាយ</th>
                                <th style="width:12%">ចំនួន</th>
                                <th style="width:14%">តម្លៃរាយ ($)</th>
                                <th style="width:14%">សរុប ($)</th>
                            </tr>
                        </thead>
                        <tbody>
                            @if($isBlank || empty($budgetItems))
                                @for($i = 1; $i <= 3; $i++)
                                    <tr>
                                        <td style="text-align:center">{{ $i }}</td>
                                        <td>&nbsp;</td>
                                        <td>&nbsp;</td>
                                        <td>&nbsp;</td>
                                        <td>&nbsp;</td>
                                    </tr>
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
            <tr>
                <td colspan="3">
                    <div><b>មូលហេតុ / ការពន្យល់លម្អិត៖</b> {{ $val($staffRequest->reason_explanation, '__________________________________________________________________________') }}</div>
                    <div style="margin-top:3px;">ព័ត៌មានបន្ថែម៖ {{ $val($staffRequest->additional_info, '__________________________________________________________________________________') }}</div>
                </td>
            </tr>

            <tr><td colspan="3" class="sec-head">៤. ឯកសារភ្ជាប់ និងការបញ្ជាក់របស់អ្នកស្នើសុំ</td></tr>
            <tr>
                <td colspan="3">
                    <span class="chk">{{ $mark(in_array('payroll_report', $attachTypes, true)) }} របាយការណ៍ប្រាក់ខែ</span>
                    <span class="chk">{{ $mark(in_array('attendance', $attachTypes, true)) }} វត្តមាន</span>
                    <span class="chk">{{ $mark(in_array('ot', $attachTypes, true)) }} OT</span>
                    <span class="chk">{{ $mark(in_array('commission', $attachTypes, true)) }} Commission</span>
                    <span class="chk">{{ $mark(in_array('quotation', $attachTypes, true)) }} សម្រង់តម្លៃ (Quotation)</span>
                    <span class="chk">{{ $mark(in_array('invoice_receipt', $attachTypes, true)) }} វិក្កយបត្រ/បង្កាន់ដៃ</span>
                    <span class="chk">{{ $mark(in_array('other', $attachTypes, true)) }} ផ្សេងៗ៖ {{ $val($staffRequest->other_attachment_type, '__________') }}</span>
                </td>
            </tr>
            <tr>
                <td>ខ្ញុំសូមបញ្ជាក់ថា ព័ត៌មានខាងលើពិតប្រាកដតាមការយល់ដឹងរបស់ខ្ញុំ។</td>
                <td>ហត្ថលេខាអ្នកស្នើសុំ៖ {{ $val($staffRequest->requester_signature) }}</td>
                <td>កាលបរិច្ឆេទ៖ {{ $dateStr($staffRequest->requester_signed_at ?? null) }}</td>
            </tr>

            <tr><td colspan="3" class="sec-head">៥. ការពិនិត្យរបស់ប្រធានផ្នែក</td></tr>
            <tr>
                <td>
                    <span class="chk">{{ $mark(($staffRequest->dept_head_status ?? '') === 'agreed') }} ឯកភាព</span>
                    <span class="chk">{{ $mark(($staffRequest->dept_head_status ?? '') === 'disagreed') }} មិនឯកភាព</span>
                    <span class="chk">{{ $mark(($staffRequest->dept_head_status ?? '') === 'need_more_info') }} ត្រូវការព័ត៌មានបន្ថែម</span>
                </td>
                <td colspan="2">មតិយោបល់៖ {{ $val($staffRequest->dept_head_comment, '________________________________________________') }}</td>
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
                    <span class="chk">{{ $mark(($staffRequest->hr_verify_status ?? '') === 'need_further_check') }} ត្រូវពិនិត្យបន្ថែម</span>
                </td>
                <td>ទឹកប្រាក់ត្រូវកែតម្រូវ/ផ្តល់ជូន៖ ${{ $money($staffRequest->adjusted_amount ?? null) }}</td>
            </tr>
            <tr>
                <td colspan="3">លទ្ធផល / ការបកស្រាយ៖ {{ $val($staffRequest->hr_verify_result, '__________________________________________________________________________') }}</td>
            </tr>
            <tr>
                <td>អ្នកផ្ទៀងផ្ទាត់៖ {{ $val($staffRequest->hr_verifier_name) }}</td>
                <td>ហត្ថលេខា៖ {{ $val($staffRequest->hr_verifier_signature) }}</td>
                <td>កាលបរិច្ឆេទ៖ {{ $dateStr($staffRequest->hr_verified_at ?? null) }}</td>
            </tr>

            <tr><td colspan="3" class="sec-head">៧. ការសម្រេច និងអនុម័ត</td></tr>
            <tr>
                <td colspan="2">
                    <span class="chk">{{ $mark(($staffRequest->approval_status ?? '') === 'approved') }} អនុម័ត</span>
                    <span class="chk">{{ $mark(($staffRequest->approval_status ?? '') === 'partial_approved') }} អនុម័តមួយផ្នែក</span>
                    <span class="chk">{{ $mark(($staffRequest->approval_status ?? '') === 'rejected') }} មិនអនុម័ត</span>
                    <span class="chk">{{ $mark(($staffRequest->approval_status ?? '') === 'waiting_review') }} រង់ចាំការពិនិត្យ</span>
                </td>
                <td><b>ចំនួនទឹកប្រាក់អនុម័ត៖ ${{ $money($staffRequest->approved_amount ?? null) }}</b></td>
            </tr>
            <tr>
                <td colspan="3">មូលហេតុ / លក្ខខណ្ឌ៖ {{ $val($staffRequest->approval_reason, '___________________________________________________________________________') }}</td>
            </tr>
            <tr>
                <td>អ្នកអនុម័ត៖ {{ $val($staffRequest->approver_name) }}</td>
                <td>តួនាទី៖ {{ $val($staffRequest->approver_position) }}</td>
                <td>ហត្ថលេខា៖ {{ $val($staffRequest->approver_signature) }}</td>
            </tr>

            <tr><td colspan="3" class="sec-head">៨. ការអនុវត្ត ការបើកថវិកា និងបិទសំណើ</td></tr>
            <tr>
                <td colspan="2">
                    <span class="chk">{{ $mark(in_array('adjusted_in_system', $execActions, true)) }} បានកែតម្រូវក្នុងប្រព័ន្ធ</span>
                    <span class="chk">{{ $mark(in_array('paid_disbursed', $execActions, true)) }} បានទូទាត់ / បើកថវិកា</span>
                    <span class="chk">{{ $mark(in_array('settlement_required', $execActions, true)) }} ត្រូវទូទាត់វិក្កយបត្រសងវិញ</span>
                    <span class="chk">{{ $mark(in_array('notified', $execActions, true)) }} បានជូនដំណឹង</span>
                    <span class="chk">{{ $mark(in_array('waiting', $execActions, true)) }} កំពុងរង់ចាំ</span>
                </td>
                <td>ថ្ងៃអនុវត្ត៖ {{ $dateStr($staffRequest->executed_at ?? null) }}</td>
            </tr>
            <tr>
                <td colspan="2">លេខប្រតិបត្តិការ / បង្កាន់ដៃ៖ {{ $val($staffRequest->transaction_reference, '__________________________') }}</td>
                <td>អ្នកទទួលប្រាក់៖ {{ $val($staffRequest->payee_name) }}</td>
            </tr>
            <tr>
                <td colspan="2">
                    ស្ថានភាព៖
                    <span class="chk">{{ $mark(($staffRequest->status ?? '') === 'completed') }} COMPLETED – បានបញ្ចប់</span>
                    <span class="chk">{{ $mark(($staffRequest->status ?? '') === 'pending') }} PENDING – កំពុងរង់ចាំ</span>
                    <span class="chk">{{ $mark(($staffRequest->status ?? '') === 'rejected') }} REJECTED – មិនអនុម័ត</span>
                </td>
                <td>ហត្ថលេខាអ្នកទទួល៖ {{ $val($staffRequest->payee_signature) }}</td>
            </tr>
        </table>

        <div class="footer-note">
            ឯកសារផ្លូវការរបស់ក្រុមហ៊ុន • ត្រូវរក្សាទុកក្នុងសំណុំឯកសារ HR / Administration &amp; Finance
        </div>
    </div>
</body>
</html>
