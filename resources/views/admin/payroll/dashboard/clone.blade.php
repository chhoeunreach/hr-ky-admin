@extends('layouts.master')
@section('title', __('index.payroll_center'))
@section('action', __('index.payroll_center_overview'))
@section('styles')
  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
  <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@400;500;600;700&family=Noto+Sans+Khmer:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet" />
  <style>
    #hr-payroll-clone {
      --bg: #f8fafc;
      --surface: #ffffff;
      --border: #e2e8f0;
      --border-strong: #cbd5e1;
      --ink: #0f172a;
      --muted: #64748b;
      --emerald: #15803d;
      --emerald-dark: #166534;
      --amber: #b45309;
      --amber-bg: #fff2cc;
      --green-head: #4ed68b;
      --green-alt: #e8f5e9;
      --cyan-head: #4ed6e3;
      --cyan-alt: #e0f7fa;
      --red: #dc2626;
      --blue: #1d4ed8;
      font-family: 'Plus Jakarta Sans', 'Noto Sans Khmer', system-ui, sans-serif;
      color: var(--ink);
    }
    #hr-payroll-clone * { box-sizing: border-box; }
    #hr-payroll-clone .mono { font-family: 'JetBrains Mono', monospace; font-variant-numeric: tabular-nums; }
    #hr-payroll-clone .khmer { font-family: 'Noto Sans Khmer', 'Plus Jakarta Sans', sans-serif; }
    #hr-payroll-clone header.topbar {
      position: sticky;
      top: 60px;
      z-index: 20;
      background: var(--surface);
      border: 1px solid var(--border);
      border-radius: 8px;
      margin-bottom: 16px;
    }
    #hr-payroll-clone .topbar-inner {
      padding: 0 16px;
      height: 58px;
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 16px;
    }
    #hr-payroll-clone .brand {
      display: flex;
      align-items: center;
      gap: 10px;
      font-weight: 700;
      font-size: 15px;
      white-space: nowrap;
      flex-shrink: 0;
      cursor: pointer;
      background: none;
      border: none;
      color: var(--ink);
      padding: 0;
      font-family: inherit;
    }
    #hr-payroll-clone .payroll-brand-image {
      display: block;
      width: 58px;
      height: 40px;
      object-fit: contain;
      flex-shrink: 0;
    }
    #hr-payroll-clone .print-sheet .payroll-brand-image {
      width: 92px;
      height: 64px;
    }
    #hr-payroll-clone nav.tabs {
      display: flex;
      align-items: center;
      gap: 4px;
      overflow-x: auto;
      flex: 1;
    }
    #hr-payroll-clone nav.tabs button {
      border: none;
      background: none;
      padding: 18px 10px;
      font-size: 13px;
      font-weight: 500;
      color: var(--muted);
      border-bottom: 2px solid transparent;
      cursor: pointer;
      white-space: nowrap;
      flex-shrink: 0;
      font-family: inherit;
    }
    #hr-payroll-clone nav.tabs button:hover { color: var(--ink); }
    #hr-payroll-clone nav.tabs button.active {
      color: var(--ink);
      font-weight: 600;
      border-bottom-color: var(--emerald);
    }
    #hr-payroll-clone .actions { display: flex; align-items: center; gap: 8px; flex-shrink: 0; }
    #hr-payroll-clone .btn {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      border: 1px solid var(--border-strong);
      background: #fff;
      color: var(--ink);
      border-radius: 6px;
      padding: 7px 12px;
      font-size: 12px;
      font-weight: 600;
      cursor: pointer;
      white-space: nowrap;
      font-family: inherit;
    }
    #hr-payroll-clone .btn:hover { background: #f1f5f9; }
    #hr-payroll-clone .btn-primary {
      background: var(--emerald);
      border-color: var(--emerald);
      color: #fff;
    }
    #hr-payroll-clone .btn-primary:hover { background: var(--emerald-dark); }
    #hr-payroll-clone .btn-amber {
      background: #fffbeb;
      border-color: #fcd34d;
      color: #78350f;
    }
    #hr-payroll-clone .btn-amber:hover { background: #fef3c7; }
    #hr-payroll-clone .btn-danger {
      color: #b91c1c;
      border-color: transparent;
      background: transparent;
      padding: 4px 6px;
      font-size: 12px;
    }
    #hr-payroll-clone .btn-danger:hover { background: #fef2f2; }
    #hr-payroll-clone .clone-main {
      display: flex;
      flex-direction: column;
      gap: 20px;
    }
    #hr-payroll-clone .meta-bar {
      display: flex;
      flex-wrap: wrap;
      align-items: flex-end;
      justify-content: space-between;
      gap: 14px;
      padding-bottom: 16px;
      border-bottom: 1px solid var(--border);
    }
    #hr-payroll-clone .meta-kicker { font-size: 12px; color: var(--muted); }
    #hr-payroll-clone .meta-title { margin: 4px 0 0; font-size: 20px; font-weight: 700; color: var(--ink); }
    #hr-payroll-clone .meta-controls { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
    #hr-payroll-clone .seg {
      display: inline-flex;
      background: #f1f5f9;
      border: 1px solid var(--border);
      border-radius: 6px;
      padding: 2px;
    }
    #hr-payroll-clone .seg button {
      border: none;
      background: transparent;
      color: var(--muted);
      padding: 5px 10px;
      font-size: 11px;
      font-weight: 600;
      border-radius: 4px;
      cursor: pointer;
      white-space: nowrap;
      font-family: inherit;
    }
    #hr-payroll-clone .seg button.active {
      background: #fff;
      color: var(--ink);
      box-shadow: 0 1px 2px rgba(0,0,0,0.06);
    }
    #hr-payroll-clone .kpi-grid {
      display: grid;
      grid-template-columns: repeat(4, minmax(0, 1fr));
      background: var(--surface);
      border: 1px solid var(--border);
      border-radius: 8px;
      overflow: hidden;
    }
    #hr-payroll-clone .kpi { padding: 14px 18px; border-right: 1px solid var(--border); }
    #hr-payroll-clone .kpi:last-child { border-right: none; }
    #hr-payroll-clone .kpi-label { font-size: 12px; color: var(--muted); font-weight: 500; }
    #hr-payroll-clone .kpi-val { font-size: 22px; font-weight: 700; margin-top: 4px; }
    #hr-payroll-clone .kpi-sub { font-size: 11px; color: var(--muted); margin-top: 3px; }
    #hr-payroll-clone .card {
      background: var(--surface);
      border: 1px solid var(--border);
      border-radius: 8px;
      overflow: hidden;
      margin-bottom: 0;
    }
    #hr-payroll-clone .card-head {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      justify-content: space-between;
      gap: 10px;
      padding: 14px 18px;
      border-bottom: 1px solid var(--border);
    }
    #hr-payroll-clone .card-head h2 { margin: 0; font-size: 15px; font-weight: 600; }
    #hr-payroll-clone .card-head p { margin: 2px 0 0; font-size: 12px; color: var(--muted); }
    #hr-payroll-clone .table-wrap { overflow-x: auto; }
    #hr-payroll-clone table {
      width: 100%;
      border-collapse: collapse;
      font-size: 12px;
      font-variant-numeric: tabular-nums;
    }
    #hr-payroll-clone th, #hr-payroll-clone td { padding: 6px 8px; border-bottom: 1px solid #f1f5f9; text-align: left; }
    #hr-payroll-clone th.num, #hr-payroll-clone td.num { text-align: right; }
    #hr-payroll-clone th.ctr, #hr-payroll-clone td.ctr { text-align: center; }
    #hr-payroll-clone tr.green-head th { background: var(--emerald); color: #fff; border-color: rgba(255,255,255,0.12); font-weight: 600; white-space: nowrap; }
    #hr-payroll-clone tr.amber-head th { background: #fffbeb; color: #78350f; border-bottom: 1px solid #fcd34d; white-space: nowrap; }
    #hr-payroll-clone tr.cyan-head th { background: #ecfeff; color: #164e63; border-bottom: 1px solid #a5f3fc; white-space: nowrap; }
    #hr-payroll-clone tr.dept-head th { background: #f8fafc; color: var(--blue); border-bottom: 1px solid var(--border); white-space: nowrap; }
    #hr-payroll-clone tr.alt { background: #f8fafc; }
    #hr-payroll-clone tr.total td { background: var(--amber-bg); font-weight: 700; border-top: 2px solid #f59e0b; border-bottom: none; white-space: nowrap; }
    #hr-payroll-clone tr.cyan-total td { background: #ecfeff; font-weight: 700; border-top: 1px solid #67e8f9; white-space: nowrap; }
    #hr-payroll-clone input.cell, #hr-payroll-clone select.ctrl, #hr-payroll-clone input.ctrl {
      font-family: inherit;
      font-size: 12px;
      color: var(--ink);
    }
    #hr-payroll-clone input.cell {
      width: 100%;
      min-width: 56px;
      border: 1px solid transparent;
      background: transparent;
      border-radius: 4px;
      padding: 4px 5px;
      text-align: right;
      font-family: 'JetBrains Mono', monospace;
      font-variant-numeric: tabular-nums;
    }
    #hr-payroll-clone input.cell.txt {
      text-align: left;
      font-family: 'Noto Sans Khmer', 'Plus Jakarta Sans', sans-serif;
      font-weight: 500;
      min-width: 120px;
    }
    #hr-payroll-clone input.cell:hover { border-color: var(--border-strong); background: #f8fafc; }
    #hr-payroll-clone input.cell:focus { outline: none; border-color: var(--emerald); background: #fff; box-shadow: 0 0 0 2px rgba(21,128,61,0.12); }
    #hr-payroll-clone .ctrl {
      border: 1px solid var(--border-strong);
      border-radius: 6px;
      background: #fff;
      padding: 6px 10px;
    }
    #hr-payroll-clone .split-2 { display: grid; grid-template-columns: 5fr 7fr; gap: 20px; align-items: stretch; }
    #hr-payroll-clone .pie-box { padding: 18px; display: flex; flex-wrap: wrap; align-items: center; justify-content: center; gap: 20px; }
    #hr-payroll-clone .legend { list-style: none; margin: 0; padding: 0; flex: 1; min-width: 180px; }
    #hr-payroll-clone .legend li { display: flex; align-items: center; justify-content: space-between; gap: 10px; padding: 5px 6px; font-size: 12px; border-bottom: 1px solid #f1f5f9; }
    #hr-payroll-clone .swatch { width: 10px; height: 10px; border-radius: 2px; display: inline-block; flex-shrink: 0; }
    #hr-payroll-clone .bar-track { width: 100%; height: 16px; background: #f1f5f9; border-radius: 2px; overflow: hidden; }
    #hr-payroll-clone .bar-fill { height: 100%; background: var(--red); border-radius: 2px; }
    #hr-payroll-clone .status-btn {
      border: none;
      border-radius: 4px;
      padding: 4px 8px;
      font-size: 11px;
      font-weight: 600;
      cursor: pointer;
      white-space: nowrap;
    }
    #hr-payroll-clone .status-paid { background: #ecfdf5; color: #065f46; }
    #hr-payroll-clone .status-pending { background: #f1f5f9; color: #475569; }
    #hr-payroll-clone .print-sheet {
      background: #fff;
      border: 1px solid var(--border-strong);
      border-radius: 8px;
      padding: 22px;
      overflow-x: auto;
    }
    #hr-payroll-clone .classic th, #hr-payroll-clone .classic td { border: 1px solid #94a3b8; padding: 4px 6px; font-size: 11px; }
    #hr-payroll-clone .classic th.c-green { background: var(--green-head); color: #000; font-weight: 700; }
    #hr-payroll-clone .classic th.c-bill { background: var(--amber-bg); color: #000; font-family: 'JetBrains Mono', monospace; }
    #hr-payroll-clone .classic th.c-cyan { background: var(--cyan-head); color: #000; font-weight: 700; }
    #hr-payroll-clone .classic tr.c-alt td { background: var(--green-alt); }
    #hr-payroll-clone .classic tr.c-cyan-alt td { background: var(--cyan-alt); }
    #hr-payroll-clone .classic tr.c-tot td, #hr-payroll-clone .classic-dashed tfoot td { background: var(--amber-bg); font-weight: 700; border-color: #64748b; }
    #hr-payroll-clone .classic-dashed th, #hr-payroll-clone .classic-dashed td { border: 1px dashed #94a3b8; padding: 4px 6px; font-size: 11px; }
    #hr-payroll-clone .dept-frame { border: 2px solid #0f172a; margin-top: 20px; }
    #hr-payroll-clone .dept-frame-head { display: flex; align-items: center; border-bottom: 1px solid #0f172a; }
    #hr-payroll-clone .gold-title { color: #d97706; font-size: 19px; font-weight: 700; text-align: center; margin: 0; flex: 1; }
    #hr-payroll-clone .ok-text { color: #047857; font-weight: 600; }
    #hr-payroll-clone .warn-text { color: #b45309; font-weight: 600; }
    #hr-payroll-clone .err-text { color: #b91c1c; font-weight: 600; }
    #hr-payroll-clone .toast {
      position: fixed;
      right: 18px;
      bottom: 18px;
      background: #0f172a;
      color: #fff;
      padding: 10px 14px;
      border-radius: 6px;
      font-size: 12px;
      font-weight: 500;
      z-index: 60;
      box-shadow: 0 10px 25px rgba(0,0,0,0.18);
    }
    #hr-payroll-clone .clone-footer {
      padding: 16px 4px 8px;
      border-top: 1px solid var(--border);
      display: flex;
      flex-wrap: wrap;
      justify-content: space-between;
      gap: 10px;
      font-size: 12px;
      color: var(--muted);
      margin-top: 16px;
    }
    #print-all-container { display: none; }
    #salary-list { width: min(940px, 95vw); max-height: 85vh; margin: auto; padding: 0; border: 0; border-radius: 14px; color: var(--ink); }
    #salary-list::backdrop { background: #0f172a70; }
    #salary-list .card-head { position: sticky; top: 0; background: white; z-index: 1; }
    #salary-list-body { padding: 16px; }
    #hr-payroll-clone tr[data-salary-group] { cursor: pointer; }
    #hr-payroll-clone tr[data-salary-group]:hover td { background: #edf6ff; }
    #hr-payroll-clone .salary-link { color: #1757ae; border: none; background: transparent; font: inherit; font-weight: 600; text-decoration: underline; white-space: nowrap; }
    @media (max-width: 960px) {
      #hr-payroll-clone .kpi-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
      #hr-payroll-clone .split-2 { grid-template-columns: 1fr; }
    }
    #hr-payroll-clone .print-sheet { overflow-x: auto; }
    #hr-payroll-clone .sheet-content { min-width: 1100px; }
    @media print {
      #hr-payroll-clone .sheet-content { min-width: 0; }
      #hr-payroll-clone .print-sheet { overflow: visible; }
      #hr-payroll-clone .print-sheet tr { break-inside: avoid; }
      @page { size: A3 landscape; margin: 0; }
      body { background: #fff !important; -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
      body > :not(.main-wrapper),
      .main-wrapper > :not(.page-wrapper),
      .page-wrapper > :not(.page-content),
      .page-content > :not(#hr-payroll-clone),
      #hr-payroll-clone > :not(#print-all-container) { display: none !important; }
      html, body, body .main-wrapper, body .main-wrapper .page-wrapper,
      body .main-wrapper .page-wrapper .page-content, #hr-payroll-clone {
        display: block !important;
        width: auto !important;
        height: auto !important;
        min-height: 0 !important;
        margin: 0 !important;
        padding: 0 !important;
        overflow: visible !important;
        background: white !important;
      }
      #print-all-container { display: block !important; padding: 8mm; }
      #hr-payroll-clone .print-sheet :is(th, td) { font-size: 8pt; padding: 3px; white-space: normal; }
      #hr-payroll-clone .print-sheet { border: none !important; padding: 0 !important; }
    }
    /* Branch filter: All, one or several branches. */
    #hr-payroll-clone .branch-filter { position: relative; }
    #hr-payroll-clone .branch-filter > summary { list-style: none; cursor: pointer; display: inline-flex; align-items: center; gap: 6px; min-width: 170px; justify-content: space-between; user-select: none; }
    #hr-payroll-clone .branch-filter > summary::-webkit-details-marker { display: none; }
    #hr-payroll-clone .branch-filter > summary::after { content: '▾'; font-size: 11px; color: #64748b; }
    #hr-payroll-clone .branch-filter[open] > summary { border-color: #3b82f6; box-shadow: 0 0 0 3px rgba(59,130,246,.12); }
    #hr-payroll-clone .branch-menu { position: absolute; right: 0; top: calc(100% + 6px); z-index: 30; width: 270px; padding: 10px; background: #fff; border: 1px solid #dbe3ee; border-radius: 10px; box-shadow: 0 12px 28px rgba(15,23,42,.14); }
    #hr-payroll-clone .branch-menu input[type=search] { width: 100%; margin-bottom: 8px; }
    #hr-payroll-clone .branch-list { max-height: 240px; overflow-y: auto; margin: 0 -4px; }
    #hr-payroll-clone .branch-menu label { display: flex; align-items: center; gap: 8px; padding: 6px 4px; border-radius: 6px; font-size: 13px; cursor: pointer; margin: 0; }
    #hr-payroll-clone .branch-menu label:hover { background: #f1f5f9; }
    #hr-payroll-clone .branch-menu .branch-all { font-weight: 600; border-bottom: 1px solid #e2e8f0; border-radius: 0; padding-bottom: 8px; margin-bottom: 4px; }
    #hr-payroll-clone .branch-actions { display: flex; justify-content: space-between; align-items: center; gap: 8px; margin-top: 8px; padding-top: 8px; border-top: 1px solid #e2e8f0; }
    #hr-payroll-clone .branch-count { font-size: 12px; color: #64748b; }
    @media print { #hr-payroll-clone .branch-filter { display: none; } }
  </style>
@endsection
@section('main-content')
@include('admin.payroll.center.tabs')
<div id="hr-payroll-clone">
  <header class="topbar">
    <div class="topbar-inner">
      <button type="button" class="brand" onclick="setTab('overview')" id="brand-btn"></button>
      <nav class="tabs" id="nav-tabs"></nav>
      <div class="actions">
        <button type="button" class="btn" onclick="exportCsv()">CSV</button>
        <button type="button" class="btn btn-primary" onclick="window.print()">Print One Page</button>
      </div>
    </div>
  </header>
  <div id="screen-view" class="clone-main"></div>
  <div id="print-all-container"></div>
  <dialog id="salary-list" aria-labelledby="salary-list-title">
    <div class="card-head">
      <h2 id="salary-list-title">Salary list</h2>
      <form method="dialog"><button class="btn" type="submit">Close</button></form>
    </div>
    <div id="salary-list-body" aria-live="polite"></div>
  </dialog>
  <div id="footer" class="clone-footer"></div>
  <div id="toast" class="toast" style="display:none;"></div>
</div>
@endsection
@section('scripts')

  <script>
    const LOGO = @json(asset('assets/images/kneayerng-app-logo.png'));
    const state = @json($payrollCloneData);
    const canViewSalaries = @json(\Illuminate\Support\Facades\Gate::allows('view_monthly_payroll'));
    const salaryList = document.getElementById('salary-list');
    let salaryRequest;
    salaryList.addEventListener('close', () => {
      salaryRequest?.abort();
      document.getElementById('salary-list-body').replaceChildren();
    });
    document.getElementById('screen-view').addEventListener('click', async event => {
      const row = event.target.closest('tr[data-salary-group]');
      if (!row || !canViewSalaries) return;
      const content = document.getElementById('salary-list-body');
      const url = new URL(window.location.href);
      url.searchParams.set('month',state.startDate.slice(0,7));
      url.searchParams.set('salary_list',row.dataset.salaryGroup);
      url.searchParams.set('group_id',row.dataset.id);
      document.getElementById('salary-list-title').textContent =
        'Salary list · '+row.cells[0].textContent.trim()+' · '+state.startDate.slice(0,7);
      content.textContent = 'Loading salaries…';
      salaryList.showModal();
      salaryRequest = new AbortController();
      try {
        const response = await fetch(url, {headers:{Accept:'application/json'},signal:salaryRequest.signal});
        if (!response.ok) throw new Error();
        const items = await response.json();
        if (!items.length) {
          content.textContent = 'No payslips for this month.';
          return;
        }
        const columns = ['base','raise','gross','net'];
        const amounts = item => columns.map(key=>{
          const mark = item?.fallback && ['base','raise'].includes(key);
          return '<td class="num mono">'+money(item ? item[key] : sum(items,key))+(mark?'*':'')+'</td>';
        }).join('');
        content.innerHTML = '<div class="table-wrap"><table><thead><tr class="green-head"><th>Employee</th><th>Base</th><th>Raise</th><th>Gross</th><th>Net Pay</th><th>Status</th></tr></thead><tbody>'
          + items.map(item=>'<tr><td class="khmer">'+esc(item.name)+'</td>'+amounts(item)+'<td>'+esc(item.status)+'</td></tr>').join('')
          + '<tr class="total"><td>Total ('+items.length+')</td>'+amounts(null)+'<td></td></tr></tbody></table></div>'
          + (items.some(item=>item.fallback)?'<small>* No verified split. Base uses gross less raises for this month.</small>':'');
      } catch (error) {
        if (error.name!=='AbortError') content.textContent = 'Unable to load salaries. Please close and try again.';
      }
    });
    const currency = @json($currency);
    let activeTab = 'overview';
    let lang = 'both';
    let deptSearch = '';
    let deptSort = 'gross_salary';
    const money = v => esc(currency) + Number(v).toLocaleString('en-US', {minimumFractionDigits:2, maximumFractionDigits:2});
    const sum = (rows,key) => rows.reduce((total,row) => total + Number(row[key]),0);
    const branchColumns = {
      branch_name:'សាខា|Branch', staff_count:'បុគ្គលិក|Staff', base:'ប្រាក់ខែគោល|Base',
      raise:'តម្លើង|Raise', gross_salary:'សរុប|Gross', loan:'ខ្ចីលុយ|- Loan',
      absence:'អវត្តមាន|- Absent', deduction:'កាត់|- Deduct', leave:'មិនឈប់|+ Leave',
      sales:'លក់|+ Sales', wrap:'អ៊ុត|+ Wrap', gear:'សម្ភារ|+ Gear',
      bonus:'លើកទឹកចិត្ត|+ Bonus', net_salary:'ប្រាក់ត្រូវបើក|Net Pay', status:'Status', action:''
    };
    const deptColumns = {dept_name:'ផ្នែក|Department', staff_count:branchColumns.staff_count,
      base:branchColumns.base, raise:'ប្រាក់ដំឡើង|Raise', gross_salary:'សរុប|Total',
      bar:'ទំហំចំណាយ|Cost', share:'ភាគរយ|Share', action:''};
    const unavailable = new Set(['leave','sales','wrap','gear']);
    const denoms = [100,50,20,5,1];
    function billCounts(row) {
      let cents = Math.max(0, Math.round(Number(row.net_salary)*100));
      return denoms.map(d=>{
        const count = Math.floor(cents/(100*d));
        cents %= 100*d;
        return count;
      });
    }
    function countsFor(rows) {
      return rows.reduce((acc,row)=>billCounts(row).map((v,i)=>acc[i]+v),denoms.map(()=>0));
    }
    function share(value,total) {
      return total ? (100*value/total).toFixed(2)+'%' : '—';
    }
    function status(row) {
      if (!Number(row.slip_count)) return 'No payslips';
      if (!Number(row.paid_count)) return 'Unpaid';
      return Number(row.paid_count) === Number(row.slip_count) ? 'Paid' : 'Partially paid';
    }
    function table(title, rows, columns, controls = '', printing = false) {
      const keys = Object.keys(columns).filter(key=>!printing || !['status','action'].includes(key));
      const fullList = columns===branchColumns || rows.length===state.departments.length;
      const gross = sum(rows,'gross_salary');
      const missing = sum(rows,'missing_parts');
      const note = missing ? '<small class="d-block px-3 py-1">* '+missing+' payslip(s) without a verified split use gross less raises for this month as Base.</small>' : '';
      const max = Math.max(0,...rows.map(row=>Number(row.gross_salary)));
      const head = keys.map(key => '<th>'+columns[key].split('|').slice(0,lang==='both'?2:1).join('<br>')+'</th>').join('');
      function cells(row, index) {
        return keys.map((key,i) => {
          if (!i) {
            const swatch = row && columns===branchColumns
              ? '<span class="swatch" style="background:'+colors[index%colors.length]+'"></span> ' : '';
            return '<td class="khmer">'+swatch+(row ? esc(row[key]) : 'Total')+'</td>';
          }
          if (key==='status') {
            if (!row) return '<td></td>';
            const label = status(row);
            return '<td><span class="status-btn '+(label==='Paid'?'status-paid':'status-pending')+'">'+label+'</span></td>';
          }
          if (key==='action') return canViewSalaries && (row || fullList) ? '<td><button type="button" class="salary-link">View salaries</button></td>' : '<td></td>';
          if (unavailable.has(key)) return '<td class="num">—</td>';
          if (key==='share') return '<td class="num mono">'+share(row?row.gross_salary:gross,gross)+'</td>';
          if (key==='bar') {
            if (!row) return '<td>Max: '+money(max)+'</td>';
            const width = max ? Math.max(0,100*row.gross_salary/max) : 0;
            return '<td style="min-width:120px"><div class="bar-track"><div class="bar-fill" style="width:'+width+'%"></div></div></td>';
          }
          const value = row ? row[key] : sum(rows,key);
          const mark = ['base','raise'].includes(key) && (row ? row.missing_parts : missing);
          return '<td class="num mono">'+(key==='staff_count'?Number(value):money(value))+(mark?'*':'')+'</td>';
        }).join('');
      }
      if (printing) {
        const salary = columns===branchColumns;
        const labels = keys.map(key=>'<th class="'+(salary?'c-green':'')+'">'+columns[key].split('|')[0]+'</th>').join('');
        const bills = salary ? denoms.map(d=>'<th class="c-bill">'+esc(currency)+d+'</th>').join('') : '';
        function printRow(row,i) {
          const notes = salary ? (row?billCounts(row):countsFor(rows)).map(n=>'<td>'+n+'</td>').join('') : '';
          return '<tr class="'+(!row?'c-tot':i%2?'c-alt':'')+'">'+cells(row,i)+notes+'</tr>';
        }
        return '<table class="'+(salary?'classic':'classic-dashed')+'"><thead><tr>'+labels+bills+'</tr></thead><tbody>'
          + rows.map(printRow).join('')
          + (salary ? printRow(null)+'</tbody>' : '</tbody><tfoot>'+printRow(null)+'</tfoot>')
          + '</table>'+note;
      }
      return '<section class="card"><div class="card-head"><h2>'+title+'</h2>'+controls+'</div>'
        + '<div class="table-wrap"><table><thead><tr class="'+(columns===deptColumns?'dept-head':'green-head')+'">'+head+'</tr></thead><tbody>'
        + rows.map((row,i) => {
          const key = columns===branchColumns?'branch_id':'dept_id';
          const attrs = canViewSalaries?' data-salary-group="'+key+'" data-id="'+Number(row[key])+'"':'';
          return '<tr class="'+(i%2?'alt':'')+'"'+attrs+'>'+cells(row,i)+'</tr>';
        }).join('')
        + '<tr class="total"'+(canViewSalaries && fullList?' data-salary-group="all" data-id="0"':'')+'>'+cells(null)+'</tr></tbody></table></div>'+note+'</section>';
    }
    function exportCsv() {
      const lines = [];
      function append(rows,columns) {
        lines.push(Object.values(columns).map(label=>label.replace('|',' / ')));
        rows.forEach(row=>lines.push(Object.keys(columns).map(key=>{
          if (key==='status') return status(row);
          if (key==='share') return share(row.gross_salary,sum(rows,'gross_salary'));
          return row[key] ?? '';
        })));
      }
      append(state.branches,branchColumns);
      lines.push([]);
      append(state.departments,deptColumns);
      if (sum(state.branches,'missing_parts')) {
        lines.push([],['Payslips using gross less current raises as Base','Count']);
        state.branches.filter(row=>row.missing_parts).forEach(row=>lines.push([row.branch_name,row.missing_parts]));
      }
      const csv = lines.map(row=>row.map(v=>'"'+String(v).replace(/"/g,'""')+'"').join(',')).join('\r\n');
      const blob = new Blob(['\uFEFF'+csv], {type:'text/csv;charset=utf-8'});
      const url = URL.createObjectURL(blob);
      const a = document.createElement('a');
      a.href = url; a.download = 'HR_Payroll_' + state.year + '_' + String(state.month).padStart(2,'0') + '.csv';
      document.body.appendChild(a); a.click(); document.body.removeChild(a); URL.revokeObjectURL(url);
    }
    const esc = (s) => String(s == null ? '' : s)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;');
    const fmtDate = (iso) => {
      if (!iso) return '';
      const pts = String(iso).split('-');
      return pts.length === 3 ? (Number(pts[1]) + '/' + Number(pts[2]) + '/' + pts[0]) : iso;
    };
    function setTab(t) { activeTab = t; render(); window.scrollTo({ top: 0, behavior: 'auto' }); }
    function setLang(l) { lang = l; render(); }
    function setMonth(m) {
      const mn = Math.max(1, Math.min(12, Number(m) || 1));
      const pad = (x) => String(x).padStart(2, '0');
      const url = new URL(window.location.href);
      url.searchParams.set('month', state.year + '-' + pad(mn));
      window.location.href = url.href;
    }
    function setYear(y) {
      const yn = Math.max(2020, Math.min(2040, Number(y) || 2026));
      const pad = (x) => String(x).padStart(2, '0');
      const url = new URL(window.location.href);
      url.searchParams.set('month', yn + '-' + pad(state.month));
      window.location.href = url.href;
    }
    function setDeptSearch(v) { deptSearch = v; render(); const inp = document.getElementById('dept-search'); if (inp) { inp.focus(); inp.setSelectionRange(v.length, v.length); } }
    // Branch filter: no branch selected in the URL means All branches.
    const branchOptions = state.branchOptions || [];
    const selectedBranchIds = (state.selectedBranchIds || []).map(Number);
    function branchFilterLabel() {
      if (!selectedBranchIds.length || selectedBranchIds.length >= branchOptions.length) return 'All branches';
      if (selectedBranchIds.length === 1) return (branchOptions.find(b => b.id === selectedBranchIds[0]) || {}).name || '1 branch';
      return selectedBranchIds.length + ' branches';
    }
    function branchFilterHtml() {
      if (branchOptions.length <= 1) {
        return branchOptions.length ? '<span class="ctrl">'+esc(branchOptions[0].name)+'</span>' : '';
      }
      const all = !selectedBranchIds.length;
      const items = branchOptions.map(b => '<label data-branch-name="'+esc(b.name.toLowerCase())+'"><input type="checkbox" class="form-check-input m-0" value="'+b.id+'" '
        + (all || selectedBranchIds.includes(b.id) ? 'checked' : '')+' onchange="syncBranchAll(this)"> '+esc(b.name)+'</label>').join('');
      return '<details class="branch-filter" id="branch-filter"><summary class="ctrl" title="Filter by branch">'+esc(branchFilterLabel())+'</summary>'
        + '<div class="branch-menu">'
        + (branchOptions.length > 6 ? '<input type="search" class="ctrl" placeholder="Search branch" oninput="searchBranches(this.value)">' : '')
        + '<label class="branch-all"><input type="checkbox" class="form-check-input m-0" data-branch-all '+(all ? 'checked' : '')+' onchange="toggleAllBranches(this.checked)"> All branches</label>'
        + '<div class="branch-list">'+items+'</div>'
        + '<div class="branch-actions"><span class="branch-count" id="branch-count"></span>'
        + '<span><button type="button" class="btn" onclick="toggleAllBranches(true)">Reset</button> '
        + '<button type="button" class="btn btn-primary" onclick="applyBranches()">Apply</button></span></div>'
        + '</div></details>';
    }
    function branchBoxes() { return Array.from(document.querySelectorAll('#branch-filter .branch-list input')); }
    function updateBranchCount() {
      const checked = branchBoxes().filter(box => box.checked).length;
      const counter = document.getElementById('branch-count');
      if (counter) counter.textContent = checked === branchOptions.length ? 'All selected' : checked + ' of ' + branchOptions.length + ' selected';
    }
    function toggleAllBranches(checked) {
      branchBoxes().forEach(box => { box.checked = checked; });
      const allBox = document.querySelector('#branch-filter [data-branch-all]');
      if (allBox) allBox.checked = checked;
      updateBranchCount();
    }
    function syncBranchAll() {
      const boxes = branchBoxes();
      const allBox = document.querySelector('#branch-filter [data-branch-all]');
      if (allBox) allBox.checked = boxes.every(box => box.checked);
      updateBranchCount();
    }
    function searchBranches(term) {
      const value = term.trim().toLowerCase();
      document.querySelectorAll('#branch-filter .branch-list label').forEach(label => {
        label.style.display = label.dataset.branchName.includes(value) ? '' : 'none';
      });
    }
    function applyBranches() {
      const ids = branchBoxes().filter(box => box.checked).map(box => box.value);
      if (!ids.length) { alert('Select at least one branch.'); return; }
      const url = new URL(window.location.href);
      url.searchParams.delete('branch_id');
      Array.from(url.searchParams.keys()).filter(key => key.startsWith('branch_ids')).forEach(key => url.searchParams.delete(key));
      if (ids.length < branchOptions.length) ids.forEach(id => url.searchParams.append('branch_ids[]', id));
      window.location.href = url.href;
    }
    document.addEventListener('click', event => {
      const filter = document.getElementById('branch-filter');
      if (filter && filter.open && !filter.contains(event.target)) filter.open = false;
    });
    document.addEventListener('toggle', event => { if (event.target.id === 'branch-filter' && event.target.open) updateBranchCount(); }, true);
    function cycleDeptSort() { deptSort = deptSort === "staff_count" ? "gross_salary" : "staff_count"; render(); }
    function slicePath(cx, cy, r, sDeg, eDeg) {
      const sw = eDeg - sDeg;
      if (sw >= 359.99) return 'M '+cx+' '+(cy-r)+' A '+r+' '+r+' 0 1 1 '+cx+' '+(cy+r)+' A '+r+' '+r+' 0 1 1 '+cx+' '+(cy-r)+' Z';
      const p = function(a) { const rd = (a - 90) * Math.PI / 180; return [cx + r * Math.cos(rd), cy + r * Math.sin(rd)]; };
      const s = p(eDeg), e = p(sDeg);
      return 'M '+cx+' '+cy+' L '+s[0]+' '+s[1]+' A '+r+' '+r+' 0 '+(sw<=180?0:1)+' 0 '+e[0]+' '+e[1]+' Z';
    }

    let chartMetric = 'staff';
    const colors = ['#3b82f6','#ea4335','#f59e0b','#16a34a','#8b5cf6','#0891b2'];
    function setMetric(metric) { chartMetric = metric; render(); }
    function renderMealsCard() {
      const both = lang === 'both';
      const key = {staff:'staff_count', gross:'gross_salary', netPay:'net_salary'}[chartMetric];
      const rawPie = state.branches.map((b,i)=>({
        nameKh:b.branch_name, val:Number(b[key]), color:colors[i%colors.length]
      })).filter(x=>x.val>0);
      const pSum = rawPie.reduce(function(s,x){ return s+x.val; }, 0);
      let ang = 0;
      const pSvg = rawPie.map(function(x) {
        const sw = pSum > 0 ? (x.val / pSum) * 360 : 0;
        const path = '<path d="'+slicePath(100,100,86,ang,ang+sw)+'" fill="'+esc(x.color)+'" stroke="#fff" stroke-width="2"/>';
        ang += sw;
        return path;
      }).join('');
      const fmtM = v => chartMetric==='staff' ? String(v) : money(v);
      const legend = rawPie.map(function(x) {
        return '<li><div style="display:flex;align-items:center;gap:6px;"><span class="swatch" style="background:'+esc(x.color)+'"></span><span class="khmer">'+esc(x.nameKh)+'</span></div>'
          + '<div class="mono"><span>'+fmtM(x.val)+'</span> <strong style="margin-left:8px;">'+((x.val/pSum)*100).toFixed(1)+'%</strong></div></li>';
      }).join('');
      return '<div class="split-2">'
        + '<section class="card"><div class="card-head"><h2>Branch Distribution</h2>'
        + '<div class="seg">'
        + [['staff','Staff'],['gross','Gross'],['netPay','Net']].map(function(pair){ return '<button type="button" class="'+(chartMetric===pair[0]?'active':'')+'" onclick="setMetric(\''+pair[0]+'\')">'+pair[1]+'</button>'; }).join('')
        + '</div></div><div class="pie-box">'
        + (rawPie.length ? '<svg viewBox="0 0 200 200" width="190" height="190">'+pSvg+'<circle cx="100" cy="100" r="46" fill="#fff"/><text x="100" y="96" text-anchor="middle" font-size="10" fill="#64748b">Total</text><text x="100" y="114" text-anchor="middle" font-size="13" font-weight="700" fill="#0f172a">'+fmtM(pSum)+'</text></svg>' : '<div style="padding:40px;color:#94a3b8;">No values</div>')
        + '<ul class="legend">'+legend+'</ul></div></section>'
        + '<section class="card"><div class="card-head"><div><h2 class="khmer">'+(both?'Meal Allowance · ':'')+'គណនាម្ហូបប្រចាំខែ</h2><p>Meal allowances are unavailable in monthly payslips.</p></div>'
        + '<span>'+state.mealDays+' days</span></div><div class="table-wrap"><table><thead><tr class="cyan-head"><th>សាខា · Branch</th><th>ចំនួន</th><th>ប្រចាំថ្ងៃ</th><th>ប្រចាំខែ</th><th>Share</th></tr></thead><tbody>'
        + mealRows(true)
        + '</tbody></table></div></section></div>';
    }
    function mealRows(screen) {
      const empty = '<td class="num">—</td>'.repeat(screen?3:2);
      return state.branches.map((b,i)=>'<tr class="'+(i%2?'c-cyan-alt':'')+'"><td>'+esc(b.branch_name)+'</td><td>'+Number(b.staff_count)+'</td>'+empty+'</tr>').join('')
        + '<tr class="cyan-total"><td>សរុប · Total</td><td>'+sum(state.branches,'staff_count')+'</td>'+empty+'</tr>'
        + '<tr class="cyan-total"><td>ក្នុងម្នាក់</td><td>ចំណាយ</td>'+empty+'</tr>';
    }
    function renderBillsCard() {
      function billRow(row) {
        const counts = row ? billCounts(row) : countsFor(state.branches);
        const amount = row ? Number(row.net_salary) : sum(state.branches,'net_salary');
        const value = counts.reduce((v,n,i)=>v+n*denoms[i],0);
        const diff = Math.round((value-amount)*100)/100;
        const data = [row?esc(row.branch_name):'សរុប · Total',money(amount),...counts,money(value),diff?money(diff):'Exact','—'];
        return '<tr class="'+(row?'':'total')+'">'+data.map(v=>'<td class="mono">'+v+'</td>').join('')+'</tr>';
      }
      return '<section class="card"><div class="card-head"><div><h2>Cash Denomination Bills · សន្លឹក</h2>'
        + '<p>Suggested denominations based on Branch Salary Ledger net pay. Actual bills are not recorded.</p></div></div>'
        + '<div class="table-wrap"><table><thead><tr class="amber-head"><th>សាខា · Branch</th><th>Net Pay</th>'
        + denoms.map(d=>'<th>'+esc(currency)+d.toFixed(2)+'</th>').join('')
        + '<th>Bills Sum</th><th>Difference</th><th>Action</th></tr></thead><tbody>'
        + state.branches.map(billRow).join('')+billRow(null)+'</tbody></table></div></section>';
    }
    function renderSavedCard() {
      const history = @json($payrollHistory);
      return '<section class="card"><div class="card-head"><h2>Saved payroll · Monthly payslips</h2></div>'
        + '<div class="table-wrap"><table><thead><tr class="dept-head"><th>Period</th><th>Saved</th><th>Staff</th><th>Gross</th><th>Net Paid</th><th>Meals</th><th>Actions</th></tr></thead><tbody>'
        + history.map(row=>{
          const url = new URL(window.location.href);
          url.searchParams.set('month',row.ym);
          return '<tr><td>'+esc(row.ym)+'</td><td>'+esc(row.saved)+'</td><td>'+Number(row.staff)+'</td><td>'+money(row.gross)+'</td><td>'+money(row.paid_net)+'</td><td>—</td><td><a href="'+esc(url.href)+'">Open</a></td></tr>';
        }).join('')+'</tbody></table></div></section>';
    }
    function buildClassicSheetHtml(logoImg) {
      const bt = {staff:sum(state.branches,'staff_count')};
      const pieRaw = state.branches.map((b,i)=>({name:b.branch_name,val:Number(b.staff_count),color:colors[i%colors.length]})).filter(x=>x.val>0);
      const pSum = pieRaw.reduce(function(s,x){ return s+x.val; }, 0);
      let ang = 0;
      const pSvg = pieRaw.map(function(x){ const sw = pSum>0?(x.val/pSum)*360:0; const p='<path d="'+slicePath(85,85,78,ang,ang+sw)+'" fill="'+esc(x.color)+'" stroke="#fff" stroke-width="1.5"/>'; ang+=sw; return p; }).join('');
      const pLeg = pieRaw.map(function(x){ return '<div style="display:flex;align-items:center;gap:6px;font-size:11px;margin:4px 0;"><span class="swatch" style="background:'+esc(x.color)+'"></span><span class="khmer">'+esc(x.name)+'</span> <strong class="mono">'+((x.val/pSum)*100).toFixed(1)+'%</strong></div>'; }).join('');
      return '<div class="print-sheet"><div class="sheet-content">'
        + '<div style="display:flex;align-items:center;justify-content:space-between;gap:16px;margin-bottom:14px;">'
        + '<div style="display:flex;align-items:center;gap:10px;font-size:11px;" class="mono">'+logoImg+'<div><div>'+fmtDate(state.startDate)+'</div><div>'+fmtDate(state.endDate)+'</div></div></div>'
        + '<h1 class="gold-title khmer">'+esc(state.companyNameKh)+' '+esc(state.reportTitleTop)+state.month+' ឆ្នាំ '+state.year+'</h1>'
        + '<div style="text-align:right;font-size:11px;"><div style="color:#1d4ed8;font-weight:700;text-decoration:underline;">HR-PAYROLL</div><div style="color:#64748b;">'+state.mealDays+' days · '+bt.staff+' staff</div></div></div>'
        + table('',state.branches,branchColumns,'',true)
        + '<small>Suggested bills for branch net pay · Staff distribution</small>'
        + '<div style="display:grid;grid-template-columns:5fr 7fr;gap:24px;align-items:center;margin:20px 0;">'
        + '<div style="display:flex;align-items:center;justify-content:center;gap:16px;"><svg viewBox="0 0 170 170" width="160" height="160">'+pSvg+'</svg><div>'+pLeg+'</div></div>'
        + '<div><div style="text-align:right;font-size:11px;margin-bottom:3px;" class="mono">'+state.mealDays+' days</div>'
        + '<table class="classic"><thead><tr><th class="c-cyan">គណនាម្ហូប</th><th class="c-cyan ctr">ចំនួន</th><th class="c-cyan num">ប្រចាំថ្ងៃ</th><th class="c-cyan num">ប្រចាំខែ</th></tr></thead><tbody>'+mealRows(false)
        + '</tbody></table></div></div>'
        + '<div class="dept-frame"><div class="dept-frame-head">'
        + '<div style="padding:8px 18px;border-right:1px solid #0f172a;">'+logoImg+'</div>'
        + '<h2 class="gold-title khmer">'+esc(state.companyNameKh)+esc(state.selectedBranchLabel)+' '+esc(state.reportTitleDept)+state.month+' ឆ្នាំ '+state.year+'</h2>'
        + '<div style="padding:8px 22px;border-left:1px solid #0f172a;text-align:center;"><strong class="khmer">សាខា</strong><div class="khmer" style="font-size:11px;">'+esc(state.selectedBranchLabel)+'</div></div></div>'
        + table('',state.departments,deptColumns,'',true)+'</div></div></div>';
    }
    function render() {
      const logoSm = LOGO ? '<img src="'+LOGO+'" class="payroll-brand-image" alt="KNEAYERNG"/>' : '';
      document.getElementById('brand-btn').innerHTML = logoSm + '<span class="khmer">គ្នាយើង HR</span>';

      const navList = [
        ['overview', 'Overview'],
        ['branches', 'Branches'],
        ['bills', 'Cash Bills'],
        ['meals', 'Meals'],
        ['departments', 'Departments'],
        ['print', 'Print Sheet'],
        ['saved', 'Saved'],
      ];
      document.getElementById('nav-tabs').innerHTML = navList.map(function(it){
        return '<button type="button" class="'+(activeTab===it[0]?'active':'')+'" onclick="setTab(\''+it[0]+'\')">'+it[1]+'</button>';
      }).join('');

      const metaBar = '<section class="meta-bar"><div>'
        + '<div class="meta-kicker">Monthly payroll · <span class="mono">'+fmtDate(state.startDate)+' – '+fmtDate(state.endDate)+'</span> · '+state.branches.length+' branches · '+state.departments.length+' departments</div>'
        + '<h1 class="meta-title khmer">'+esc(state.companyNameKh)+' · '+esc(state.reportTitleTop)+state.month+' ឆ្នាំ '+state.year+'</h1>'
        + '</div><div class="meta-controls">'
        + '<select class="ctrl" onchange="setMonth(this.value)">'+Array.from({length:12},function(_,i){return i+1;}).map(function(m){ return '<option value="'+m+'" '+(m===state.month?'selected':'')+'>Month '+m+'</option>'; }).join('')+'</select>'
        + '<input class="ctrl mono" style="width:76px;" type="number" min="2020" max="2040" value="'+state.year+'" onchange="setYear(this.value)"/>'
        + branchFilterHtml()
        + '<div class="seg"><button type="button" class="'+(lang==='km'?'active':'')+'" onclick="setLang(\'km\')">ខ្មែរ</button><button type="button" class="'+(lang==='both'?'active':'')+'" onclick="setLang(\'both\')">ខ្មែរ + EN</button></div>'
        + '</div></section>';
      const branches = table('Branch Salary Ledger · តារាងប្រាក់ខែតាមសាខា',state.branches,branchColumns);
      const departments = table('Department Payroll Breakdown · ផ្នែក',state.departments,deptColumns);
      const print = buildClassicSheetHtml(logoSm);
      const cards = [
        ['Total Staff · បុគ្គលិក',sum(state.branches,'staff_count'),state.departments.length+' departments'],
        ['Gross Salary · សរុប',money(sum(state.branches,'gross_salary')),'Monthly payslips'],
        ['Net Payout · ប្រាក់ត្រូវបើក',money(sum(state.branches,'paid_net')),money(sum(state.branches,'net_salary'))+' total net'],
        ['Monthly Meals · គណនាម្ហូប','—',state.mealDays+' calendar days']
      ];
      const kpi = '<section class="kpi-grid">'+cards.map(([label,value,note])=>
        '<div class="kpi"><div class="kpi-label">'+label+'</div><div class="kpi-val mono">'+value+'</div><div class="kpi-sub">'+note+'</div></div>'
      ).join('')+'</section>';
      let body = '';
      if (activeTab==='overview') body = kpi + branches + renderBillsCard() + renderMealsCard() + departments;
      if (activeTab==='bills') body = kpi + renderBillsCard();
      if (activeTab==='meals') body = kpi + renderMealsCard();
      if (activeTab==='saved') body = renderSavedCard();
      if (activeTab==='branches') body = kpi + branches;
      if (activeTab==='departments') {
        const rows = state.departments.filter(row=>row.dept_name.toLowerCase().includes(deptSearch.toLowerCase()));
        rows.sort((a,b)=>b[deptSort]-a[deptSort]);
        const controls = '<input id="dept-search" class="ctrl" placeholder="Search department" value="'+esc(deptSearch)+'" oninput="setDeptSearch(this.value)">'
          + '<button class="btn" onclick="cycleDeptSort()">Sort by '+(deptSort==='staff_count'?'gross':'staff')+'</button>';
        body = kpi + table('Department Payroll Breakdown · ផ្នែក',rows,deptColumns,controls);
      }
      if (activeTab==='print') body = print;
      document.getElementById('screen-view').innerHTML = metaBar + body;
      document.getElementById('print-all-container').innerHTML = print;
      document.getElementById('footer').textContent = 'Monthly payslips · '+state.selectedBranchLabel;
    }
    render();
  </script>
@endsection
