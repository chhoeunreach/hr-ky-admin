@extends('layouts.master')
@section('title', __('payroll_dashboard.title'))
@section('action', __('payroll_dashboard.title'))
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
    #hr-payroll-clone .logo {
      width: 34px;
      height: 34px;
      border-radius: 999px;
      border: 1.5px solid #d97706;
      object-fit: cover;
      flex-shrink: 0;
    }
    #hr-payroll-clone .logo-lg {
      width: 52px;
      height: 52px;
      border-radius: 999px;
      border: 2px solid #d97706;
      object-fit: cover;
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
    #hr-payroll-clone .classic tr.c-tot td { background: var(--amber-bg); font-weight: 700; border-color: #64748b; }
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
    @media (max-width: 960px) {
      #hr-payroll-clone .kpi-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
      #hr-payroll-clone .split-2 { grid-template-columns: 1fr; }
    }
    @media print {
      @page { size: A3 landscape; margin: 8mm; }
      body { background: #fff !important; -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
      .sidebar, .navbar, #hr-payroll-clone header.topbar, #screen-view, #hr-payroll-clone .clone-footer, #hr-payroll-clone .toast { display: none !important; }
      .page-wrapper { margin: 0 !important; padding: 0 !important; }
      #print-all-container { display: block !important; }
      #hr-payroll-clone .print-sheet { border: none !important; padding: 0 !important; }
    }
  </style>
@endsection
@section('main-content')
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
  <div id="footer" class="clone-footer"></div>
  <div id="toast" class="toast" style="display:none;"></div>
</div>
@endsection
@section('scripts')

  <script>
    const LOGO = "data:image/jpeg;base64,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gsu8my91o/WN70bfm1tpnzE84qaWQnu5x5HyPk4c1uzovXVl1lZhPQTmOtjA9Ko5eUkJPu8QfAjko/I/ZHxV7tdzr7RfIK+21UlFWRH1JYzg/A+Y9x5FTrAdpKrCHiN/XiOovmO5RXEsMirRvt6rxx596kh425/wC5dlg/Qe7VDfY6e2X10dtvBHCyXOIag+4n2T+afks35HmF0RQ4hS4jAJqd1wfMd4WtJ6eWmkMcosVyiIsmrZdXeC8pdNJ2S6TmWppmteTkkMaRnzwQQCvS1EohhMj3hkbWlz3O6ADmSotN2N8tU671hcKW2XSotGkY5XR0tJTSGMztBx3krm4LicZxnhAI5Z5qE7R43RYNTNdUM3y49VvOyyFHTS1MhbGbW1KkRpodEWCsaya70EMzHerHU1sTOA+fDkDKv/7r9Jj/APua1f8AtCL9pROWbanXOoLRHcaLTxbSzt445qyVkHej8ocZyQfhzV3/AHjtw/8AkSj/APaMX96xEO1G0FPEI34cSRlxGnmq7qGke4uEwse5Shfun0f/wAv2X/b4f71qJ2tLtZrjorRrLVcaKvdHcp3SNpKhknADCACeE8ua15/eL3F/wCRKX/b4v71YNRbY6w0np/7q3m1R09D3ojdLDUMk4SenEG9By6rE4ztFjGIYZLTS0Jja4ZuzyzB5K4pqOnina9styO5Zs7JtRRw75XyKrmhjM1pDImzPaON3eA4APU+4KRyJjY28LGhrfIDCg9a57XsfGXRytIMb25Dg7wLSPHPlzUyugKy4V2zWl6u68f3SltcBq+89oycADs+/OSs99nuJNmpX0O7nH1r8weGmoVti8O5KJAdV7JERbrUcRERERERERERERERERERERERERERERERERERERERERERERERERFweTSfcvg+ZkURfK8RMAy5z3YA+K8JDRc6JxVQrDfb9atPWea4XiuioKRo9uU44j5N8SfcsS6z3rs9kbNQ2D/983RpLXSBxEER95/GPuH2hao6j1Le9UXt9fe6+StmA9RpOGR+5jejR+laR2m+0jC8IDqeitNN2e4O88e4ZqWYfgNRWEOm6jP9R7hw71kzcHe2635s1s02ZLPaTlr6jOKidvl+YPcOfwWvMxOSSeZdlV8nRUE3QfFclYrjWJY5Ve0VshceA4DsAW1aOjpqOPchbb4nvVBL7St03tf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";
    const STORAGE_KEY = 'knear_yerng_standalone_hr_v1_' + @json($month);
    const SAVED_KEY = 'knear_yerng_standalone_saved_v1';
    const INITIAL_REPORT = @json($payrollCloneData);
    const INITIAL_SAVED = [];
    const EXTRA_COLORS = ['#0f766e','#be123c','#4f46e5','#ca8a04','#475569','#c026d3'];
    const DENOMS = [
      { key: 'b100', val: 100, label: '$100.00' },
      { key: 'b50', val: 50, label: '$50.00' },
      { key: 'b20', val: 20, label: '$20.00' },
      { key: 'b5', val: 5, label: '$5.00' },
      { key: 'b1', val: 1, label: '$1.00' }
    ];

    function loadJson(key, fallback) {
      try {
        const raw = localStorage.getItem(key);
        if (!raw) return fallback;
        return JSON.parse(raw);
      } catch (e) {
        return fallback;
      }
    }

    let state = loadJson(STORAGE_KEY, JSON.parse(JSON.stringify(INITIAL_REPORT)));
    let savedReports = loadJson(SAVED_KEY, JSON.parse(JSON.stringify(INITIAL_SAVED)));
    let activeTab = 'overview';
    let lang = 'both';
    let chartMetric = 'meals';
    let deptSearch = '';
    let deptSort = 'default';
    let toastTimer = null;

    function persist() {
      try { localStorage.setItem(STORAGE_KEY, JSON.stringify(state)); } catch (e) {}
      try { localStorage.setItem(SAVED_KEY, JSON.stringify(savedReports)); } catch (e) {}
    }

    function showToast(msg) {
      const el = document.getElementById('toast');
      el.textContent = msg;
      el.style.display = 'block';
      clearTimeout(toastTimer);
      toastTimer = setTimeout(function() { el.style.display = 'none'; }, 2400);
    }

    const esc = (s) => String(s == null ? '' : s)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;');
    const num = (v) => { const n = Number(v); return Number.isFinite(n) ? n : 0; };
    const fmt = (n, d) => {
      const dec = d == null ? 0 : d;
      const v = num(n);
      const s = Math.abs(v).toLocaleString('en-US', { minimumFractionDigits: dec, maximumFractionDigits: dec });
      return v < 0 ? '-$' + s : '$' + s;
    };
    const fmtPct = (p, w) => (w <= 0 ? '0.00%' : ((p / w) * 100).toFixed(2) + '%');
    const fmtDate = (iso) => {
      if (!iso) return '';
      const pts = String(iso).split('-');
      return pts.length === 3 ? (Number(pts[1]) + '/' + Number(pts[2]) + '/' + pts[0]) : iso;
    };

    const brGross = (b) => num(b.baseSalary) + num(b.salaryRaise);
    const brNet = (b) => brGross(b) - num(b.loan) - num(b.absence) - num(b.deduction)
      + num(b.noAbsenceBonus) + num(b.salesBonus) + num(b.wrapBonus) + num(b.accessoriesBonus) + num(b.incentive);
    const billSum = (bl) => num(bl.b100)*100 + num(bl.b50)*50 + num(bl.b20)*20 + num(bl.b5)*5 + num(bl.b1);
    const optimalBills = (amt) => {
      let rem = Math.max(0, Math.round(amt));
      const b100 = Math.floor(rem / 100); rem %= 100;
      const b50 = Math.floor(rem / 50); rem %= 50;
      const b20 = Math.floor(rem / 20); rem %= 20;
      const b5 = Math.floor(rem / 5); rem %= 5;
      return { b100: b100, b50: b50, b20: b20, b5: b5, b1: rem };
    };
    const deptTot = (d) => num(d.baseSalary) + num(d.salaryRaise);

    function calcTotals() {
      const t = { staff:0, base:0, raise:0, gross:0, loan:0, absence:0, deduct:0, noAbs:0, sales:0, wrap:0, acc:0, inc:0, netPaid:0, mealD:0, paidCount:0, bills:{b100:0,b50:0,b20:0,b5:0,b1:0} };
      state.branches.forEach(function(b) {
        t.staff += num(b.staffCount);
        t.base += num(b.baseSalary);
        t.raise += num(b.salaryRaise);
        t.gross += brGross(b);
        t.loan += num(b.loan);
        t.absence += num(b.absence);
        t.deduct += num(b.deduction);
        t.noAbs += num(b.noAbsenceBonus);
        t.sales += num(b.salesBonus);
        t.wrap += num(b.wrapBonus);
        t.acc += num(b.accessoriesBonus);
        t.inc += num(b.incentive);
        t.mealD += num(b.dailyMealCost);
        if (b.disbursed) {
          t.paidCount++;
          t.netPaid += brNet(b);
          DENOMS.forEach(function(d) { t.bills[d.key] += num(b.bills[d.key]); });
        }
      });
      t.billsTotal = billSum(t.bills);
      t.mealM = t.mealD * num(state.mealDays || 30);

      const dt = { staff:0, base:0, raise:0, total:0, max:1 };
      state.departments.forEach(function(d) {
        const tot = deptTot(d);
        dt.staff += num(d.staffCount);
        dt.base += num(d.baseSalary);
        dt.raise += num(d.salaryRaise);
        dt.total += tot;
        if (tot > dt.max) dt.max = tot;
      });
      return { bt: t, dt: dt };
    }

    function slicePath(cx, cy, r, sDeg, eDeg) {
      const sw = eDeg - sDeg;
      if (sw >= 359.99) return 'M '+cx+' '+(cy-r)+' A '+r+' '+r+' 0 1 1 '+cx+' '+(cy+r)+' A '+r+' '+r+' 0 1 1 '+cx+' '+(cy-r)+' Z';
      const p = function(a) { const rd = (a - 90) * Math.PI / 180; return [cx + r * Math.cos(rd), cy + r * Math.sin(rd)]; };
      const s = p(eDeg), e = p(sDeg);
      return 'M '+cx+' '+cy+' L '+s[0]+' '+s[1]+' A '+r+' '+r+' 0 '+(sw<=180?0:1)+' 0 '+e[0]+' '+e[1]+' Z';
    }

    function setTab(t) { activeTab = t; render(); window.scrollTo({ top: 0, behavior: 'auto' }); }
    function setLang(l) { lang = l; render(); }
    function setMetric(m) { chartMetric = m; render(); }
    function setMonth(m) {
      const mn = Math.max(1, Math.min(12, Number(m) || 1));
      const pad = (x) => String(x).padStart(2, '0');
      window.location.href = @json(route('payroll-dashboard.index')) + '?month=' + state.year + '-' + pad(mn);
    }
    function setYear(y) {
      const yn = Math.max(2020, Math.min(2040, Number(y) || 2026));
      const pad = (x) => String(x).padStart(2, '0');
      window.location.href = @json(route('payroll-dashboard.index')) + '?month=' + yn + '-' + pad(state.month);
    }
    function setMealDays(d) {
      state.mealDays = Math.max(1, Math.min(31, Math.round(num(d) || 30)));
      persist(); render();
    }
    function setBranchLabel(v) { state.selectedBranchLabel = v; persist(); render(); }
    function updB(i, k, v) {
      state.branches[i][k] = (k === 'nameKh' || k === 'nameEn') ? v : Math.max(0, num(v));
      persist(); render();
    }
    function updBill(i, k, v) {
      state.branches[i].bills[k] = Math.max(0, Math.round(num(v)));
      persist(); render();
    }
    function togPaid(i) { state.branches[i].disbursed = !state.branches[i].disbursed; persist(); render(); }
    function autoBillOne(i) {
      const b = state.branches[i];
      b.disbursed = true;
      b.bills = optimalBills(brNet(b));
      persist(); render(); showToast('Auto-filled bills for ' + b.nameEn);
    }
    function autoBillAll() {
      state.branches.forEach(function(b) { if (b.disbursed) b.bills = optimalBills(brNet(b)); });
      persist(); render(); showToast('Auto-filled bills for all paid branches');
    }
    function addBranch() {
      state.branches.push({
        id: 'br-' + Date.now(), nameKh: 'សាខាថ្មី', nameEn: 'New Branch',
        staffCount: 0, baseSalary: 0, salaryRaise: 0, loan: 0, absence: 0, deduction: 0,
        noAbsenceBonus: 0, salesBonus: 0, wrapBonus: 0, accessoriesBonus: 0, incentive: 0,
        disbursed: true, bills: { b100:0, b50:0, b20:0, b5:0, b1:0 }, dailyMealCost: 0,
        color: EXTRA_COLORS[state.branches.length % EXTRA_COLORS.length]
      });
      persist(); render(); showToast('Added new branch');
    }
    function delBranch(i) { state.branches.splice(i, 1); persist(); render(); }
    function updD(i, k, v) {
      state.departments[i][k] = (k === 'nameKh' || k === 'nameEn') ? v : Math.max(0, num(v));
      persist(); render();
    }
    function addDept() {
      state.departments.push({ id: 'dept-' + Date.now(), nameKh: 'ផ្នែកថ្មី', nameEn: 'New Department', staffCount: 0, baseSalary: 0, salaryRaise: 0 });
      persist(); render(); showToast('Added new department');
    }
    function delDept(i) { state.departments.splice(i, 1); persist(); render(); }
    function setDeptSearch(v) { deptSearch = v; render(); const inp = document.getElementById('dept-search'); if (inp) { inp.focus(); inp.setSelectionRange(v.length, v.length); } }
    function cycleDeptSort() {
      const order = ['default', 'total', 'staff', 'name'];
      deptSort = order[(order.indexOf(deptSort) + 1) % order.length];
      render();
    }
    function saveSnapshot() {
      const snap = JSON.parse(JSON.stringify(state));
      snap.id = 'snap-' + Date.now();
      snap.updatedAt = new Date().toISOString();
      savedReports.unshift(snap);
      persist(); render(); showToast('Saved snapshot ' + state.month + '/' + state.year);
    }
    function loadSnapshot(idx) {
      state = JSON.parse(JSON.stringify(savedReports[idx]));
      activeTab = 'overview';
      persist(); render(); showToast('Loaded ' + state.month + '/' + state.year);
    }
    function delSnapshot(idx) { savedReports.splice(idx, 1); persist(); render(); }
    function resetDefault() {
      state = JSON.parse(JSON.stringify(INITIAL_REPORT));
      persist(); render(); showToast('Reset to original figures');
    }

    function exportCsv() {
      const q = function(v) { const s = String(v); return (s.indexOf(',')>=0 || s.indexOf('"')>=0 || s.indexOf('\n')>=0) ? '"' + s.replace(/"/g,'""') + '"' : s; };
      const { bt, dt } = calcTotals();
      const lines = [];
      lines.push([state.companyNameKh + ' ' + state.reportTitleTop + state.month + ' ឆ្នាំ ' + state.year, fmtDate(state.startDate) + ' - ' + fmtDate(state.endDate)].map(q).join(','));
      lines.push('');
      lines.push(['សាខា','Branch','ចំនួនបុគ្គលិក','ប្រាក់ខែគោល','តម្លើង','សរុប','ខ្ចីលុយ','អវត្តមាន','កាត់','មិនឈប់','លក់','អ៊ុត','សម្ភារ','លើកទឹកចិត្ត','Status','ប្រាក់ត្រូវបើក','$100','$50','$20','$5','$1','ម្ហូបប្រចាំថ្ងៃ','ម្ហូបប្រចាំខែ'].map(q).join(','));
      state.branches.forEach(function(b) {
        lines.push([b.nameKh,b.nameEn,b.staffCount,b.baseSalary,b.salaryRaise,brGross(b),b.loan,b.absence,b.deduction,b.noAbsenceBonus,b.salesBonus,b.wrapBonus,b.accessoriesBonus,b.incentive,b.disbursed?'Paid':'Pending',b.disbursed?brNet(b):'',b.disbursed?b.bills.b100:'',b.disbursed?b.bills.b50:'',b.disbursed?b.bills.b20:'',b.disbursed?b.bills.b5:'',b.disbursed?b.bills.b1:'',b.dailyMealCost.toFixed(2),(b.dailyMealCost*state.mealDays).toFixed(2)].map(q).join(','));
      });
      lines.push(['សរុប','Total',bt.staff,bt.base,bt.raise,bt.gross,bt.loan,bt.absence,bt.deduct,bt.noAbs,bt.sales,bt.wrap,bt.acc,bt.inc,bt.paidCount+'/'+state.branches.length,bt.netPaid,bt.bills.b100,bt.bills.b50,bt.bills.b20,bt.bills.b5,bt.bills.b1,bt.mealD.toFixed(2),bt.mealM.toFixed(2)].map(q).join(','));
      lines.push('');
      lines.push([state.departments.length+' ផ្នែក','Department','បុគ្គលិក','ប្រាក់ខែគោល','ប្រាក់ដំឡើង','សរុប','ភាគរយ'].map(q).join(','));
      state.departments.forEach(function(d) {
        const tot = deptTot(d);
        lines.push([d.nameKh,d.nameEn,d.staffCount,d.baseSalary,d.salaryRaise,tot,fmtPct(tot,dt.total)].map(q).join(','));
      });
      lines.push(['សរុប','Total',dt.staff,dt.base,dt.raise,dt.total,'100.00%'].map(q).join(','));
      const blob = new Blob(['\uFEFF' + lines.join('\r\n')], { type: 'text/csv;charset=utf-8' });
      const url = URL.createObjectURL(blob);
      const a = document.createElement('a');
      a.href = url; a.download = 'HR_Payroll_' + state.year + '_' + String(state.month).padStart(2,'0') + '.csv';
      document.body.appendChild(a); a.click(); document.body.removeChild(a); URL.revokeObjectURL(url);
      showToast('Exported CSV');
    }

    function renderSalaryCard(bt) {
      const both = lang === 'both';
      const rows = state.branches.map(function(b, i) {
        const g = brGross(b), n = brNet(b);
        return '<tr class="'+(i%2?'alt':'')+'">'
          + '<td><div style="display:flex;align-items:center;gap:6px;"><span class="swatch" style="background:'+esc(b.color)+'"></span><div>'
          + '<input class="cell txt" value="'+esc(b.nameKh)+'" onchange="updB('+i+',\'nameKh\',this.value)"/>'
          + (both ? '<input class="cell txt" style="font-size:10px;color:#64748b;" value="'+esc(b.nameEn)+'" onchange="updB('+i+',\'nameEn\',this.value)"/>' : '')
          + '</div></div></td>'
          + '<td><input class="cell" type="number" step="1" value="'+b.staffCount+'" onchange="updB('+i+',\'staffCount\',this.value)"/></td>'
          + '<td><input class="cell" type="number" value="'+b.baseSalary+'" onchange="updB('+i+',\'baseSalary\',this.value)"/></td>'
          + '<td><input class="cell" type="number" value="'+b.salaryRaise+'" onchange="updB('+i+',\'salaryRaise\',this.value)"/></td>'
          + '<td class="num mono" style="background:rgba(16,185,129,0.06);font-weight:700;">'+fmt(g)+'</td>'
          + '<td><input class="cell" type="number" value="'+b.loan+'" onchange="updB('+i+',\'loan\',this.value)"/></td>'
          + '<td><input class="cell" type="number" value="'+b.absence+'" onchange="updB('+i+',\'absence\',this.value)"/></td>'
          + '<td><input class="cell" type="number" value="'+b.deduction+'" onchange="updB('+i+',\'deduction\',this.value)"/></td>'
          + '<td><input class="cell" type="number" value="'+b.noAbsenceBonus+'" onchange="updB('+i+',\'noAbsenceBonus\',this.value)"/></td>'
          + '<td><input class="cell" type="number" value="'+b.salesBonus+'" onchange="updB('+i+',\'salesBonus\',this.value)"/></td>'
          + '<td><input class="cell" type="number" value="'+b.wrapBonus+'" onchange="updB('+i+',\'wrapBonus\',this.value)"/></td>'
          + '<td><input class="cell" type="number" value="'+b.accessoriesBonus+'" onchange="updB('+i+',\'accessoriesBonus\',this.value)"/></td>'
          + '<td><input class="cell" type="number" value="'+b.incentive+'" onchange="updB('+i+',\'incentive\',this.value)"/></td>'
          + '<td class="num mono" style="font-weight:700;'+(b.disbursed?'background:rgba(245,158,11,0.08);':'color:#94a3b8;text-decoration:line-through;')+'">'+fmt(n)+'</td>'
          + '<td class="ctr"><button type="button" class="status-btn '+(b.disbursed?'status-paid':'status-pending')+'" onclick="togPaid('+i+')">'+(b.disbursed?'Paid':'Pending')+'</button></td>'
          + '<td class="ctr"><button type="button" class="btn-danger" onclick="delBranch('+i+')" title="Delete">✕</button></td>'
          + '</tr>';
      }).join('');
      return '<section class="card">'
        + '<div class="card-head"><div><h2 class="khmer">'+(both?'Branch Salary Ledger · ':'')+'តារាងប្រាក់ខែតាមសាខា</h2><p>Edit any cell to recalculate gross, net pay, and totals automatically.</p></div>'
        + '<button type="button" class="btn btn-primary" onclick="addBranch()">+ Add Branch</button></div>'
        + '<div class="table-wrap"><table><thead><tr class="green-head">'
        + '<th>សាខា'+(both?'<br/><small style="font-weight:400;">Branch</small>':'')+'</th>'
        + '<th class="num">បុគ្គលិក'+(both?'<br/><small style="font-weight:400;">Staff</small>':'')+'</th>'
        + '<th class="num">ប្រាក់ខែគោល'+(both?'<br/><small style="font-weight:400;">Base</small>':'')+'</th>'
        + '<th class="num">តម្លើង'+(both?'<br/><small style="font-weight:400;">Raise</small>':'')+'</th>'
        + '<th class="num">សរុប'+(both?'<br/><small style="font-weight:400;">Gross</small>':'')+'</th>'
        + '<th class="num">ខ្ចីលុយ'+(both?'<br/><small style="font-weight:400;">- Loan</small>':'')+'</th>'
        + '<th class="num">អវត្តមាន'+(both?'<br/><small style="font-weight:400;">- Absent</small>':'')+'</th>'
        + '<th class="num">កាត់'+(both?'<br/><small style="font-weight:400;">- Deduct</small>':'')+'</th>'
        + '<th class="num">មិនឈប់'+(both?'<br/><small style="font-weight:400;">+ Leave</small>':'')+'</th>'
        + '<th class="num">លក់'+(both?'<br/><small style="font-weight:400;">+ Sales</small>':'')+'</th>'
        + '<th class="num">អ៊ុត'+(both?'<br/><small style="font-weight:400;">+ Wrap</small>':'')+'</th>'
        + '<th class="num">សម្ភារ'+(both?'<br/><small style="font-weight:400;">+ Gear</small>':'')+'</th>'
        + '<th class="num">លើកទឹកចិត្ត'+(both?'<br/><small style="font-weight:400;">+ Bonus</small>':'')+'</th>'
        + '<th class="num">ប្រាក់ត្រូវបើក'+(both?'<br/><small style="font-weight:400;">Net Pay</small>':'')+'</th>'
        + '<th class="ctr">Status</th><th></th></tr></thead><tbody>' + rows
        + '<tr class="total"><td>សរុប'+(both?' · Total':'')+'</td><td class="num mono">'+bt.staff+' នាក់</td><td class="num mono">'+fmt(bt.base)+'</td><td class="num mono">'+fmt(bt.raise)+'</td><td class="num mono">'+fmt(bt.gross)+'</td><td class="num mono">'+fmt(bt.loan)+'</td><td class="num mono">'+fmt(bt.absence)+'</td><td class="num mono">'+fmt(bt.deduct)+'</td><td class="num mono">'+fmt(bt.noAbs)+'</td><td class="num mono">'+fmt(bt.sales)+'</td><td class="num mono">'+fmt(bt.wrap)+'</td><td class="num mono">'+fmt(bt.acc)+'</td><td class="num mono">'+fmt(bt.inc)+'</td><td class="num mono">'+fmt(bt.netPaid)+'</td><td class="ctr" colspan="2">'+bt.paidCount+'/'+state.branches.length+' paid</td></tr>'
        + '</tbody></table></div></section>';
    }

    function renderBillsCard(bt) {
      const both = lang === 'both';
      const rows = state.branches.map(function(b, i) {
        const net = brNet(b), sum = billSum(b.bills), diff = sum - net;
        return '<tr class="'+(i%2?'alt':'')+'">'
          + '<td><div style="display:flex;align-items:center;gap:6px;"><span class="swatch" style="background:'+esc(b.color)+'"></span><span class="khmer" style="font-weight:600;">'+esc(b.nameKh)+'</span>'+(both?'<span style="color:#64748b;font-size:11px;">· '+esc(b.nameEn)+'</span>':'')+'</div></td>'
          + '<td class="num mono">'+(b.disbursed?fmt(net):'—')+'</td>'
          + DENOMS.map(function(d){ return '<td><div style="display:flex;align-items:center;gap:4px;"><input class="cell" type="number" step="1" value="'+b.bills[d.key]+'" onchange="updBill('+i+',\''+d.key+'\',this.value)"/><span class="khmer" style="font-size:10px;color:#64748b;">សន្លឹក</span></div></td>'; }).join('')
          + '<td class="num mono">'+(b.disbursed||sum>0?fmt(sum):'—')+'</td>'
          + '<td class="num mono">'+(!b.disbursed&&sum===0?'—':(diff===0?'<span class="ok-text">Exact</span>':'<span class="'+(diff>0?'warn-text':'err-text')+'">'+(diff>0?'+':'')+fmt(diff)+'</span>'))+'</td>'
          + '<td class="ctr"><button type="button" class="btn" style="padding:4px 8px;font-size:11px;" onclick="autoBillOne('+i+')">Auto</button></td>'
          + '</tr>';
      }).join('');
      const tDiff = bt.billsTotal - bt.netPaid;
      return '<section class="card">'
        + '<div class="card-head"><div><h2>Cash Denomination Bills ($100 – $1) · <span class="khmer">សន្លឹក</span></h2><p>Compare counted banknotes against net payroll payout per branch.</p></div>'
        + '<button type="button" class="btn btn-amber" onclick="autoBillAll()">Auto-Fill All Bills</button></div>'
        + '<div class="table-wrap"><table><thead><tr class="amber-head">'
        + '<th>សាខា'+(both?' · Branch':'')+'</th><th class="num">Net Pay</th>'
        + DENOMS.map(function(d){ return '<th class="num mono">'+d.label+'</th>'; }).join('')
        + '<th class="num">Bills Sum</th><th class="num">Difference</th><th class="ctr">Action</th></tr></thead><tbody>' + rows
        + '<tr class="total"><td>សរុប (Paid)</td><td class="num mono">'+fmt(bt.netPaid)+'</td>'
        + DENOMS.map(function(d){ return '<td class="num mono">'+bt.bills[d.key]+' <span class="khmer" style="font-weight:400;font-size:10px;">សន្លឹក</span></td>'; }).join('')
        + '<td class="num mono">'+fmt(bt.billsTotal)+'</td>'
        + '<td class="num mono">'+(tDiff===0?'<span class="ok-text">Exact</span>':'<span class="warn-text">'+(tDiff>0?'+':'')+fmt(tDiff)+'</span>')+'</td><td></td></tr>'
        + '</tbody></table></div></section>';
    }

    function renderMealsCard(bt) {
      const both = lang === 'both';
      const rawPie = state.branches.map(function(b) {
        let val = 0;
        if (chartMetric === 'meals') val = num(b.dailyMealCost) * state.mealDays;
        else if (chartMetric === 'staff') val = num(b.staffCount);
        else if (chartMetric === 'netPay') val = b.disbursed ? Math.max(0, brNet(b)) : 0;
        else val = Math.max(0, brGross(b));
        return { nameKh: b.nameKh, nameEn: b.nameEn, val: val, color: b.color };
      }).filter(function(x){ return x.val > 0; });
      const pSum = rawPie.reduce(function(s,x){ return s+x.val; }, 0);
      let ang = 0;
      const pSvg = rawPie.map(function(x) {
        const sw = pSum > 0 ? (x.val / pSum) * 360 : 0;
        const path = '<path d="'+slicePath(100,100,86,ang,ang+sw)+'" fill="'+esc(x.color)+'" stroke="#fff" stroke-width="2"/>';
        ang += sw;
        return path;
      }).join('');
      const fmtM = (v) => chartMetric === 'staff' ? v + ' នាក់' : fmt(v, chartMetric === 'meals' ? 2 : 0);
      const legend = rawPie.map(function(x) {
        return '<li><div style="display:flex;align-items:center;gap:6px;"><span class="swatch" style="background:'+esc(x.color)+'"></span><span class="khmer">'+esc(x.nameKh)+(both?' <small style="color:#64748b;">· '+esc(x.nameEn)+'</small>':'')+'</span></div>'
          + '<div class="mono"><span>'+fmtM(x.val)+'</span> <strong style="margin-left:8px;">'+((x.val/pSum)*100).toFixed(1)+'%</strong></div></li>';
      }).join('');
      const mRows = state.branches.map(function(b, i) {
        const mo = num(b.dailyMealCost) * state.mealDays;
        return '<tr class="'+(i%2?'alt':'')+'">'
          + '<td><div style="display:flex;align-items:center;gap:6px;"><span class="swatch" style="background:'+esc(b.color)+'"></span><span class="khmer" style="font-weight:500;">'+esc(b.nameKh)+'</span>'+(both?'<span style="color:#64748b;font-size:11px;">· '+esc(b.nameEn)+'</span>':'')+'</div></td>'
          + '<td class="num mono">'+b.staffCount+' នាក់</td>'
          + '<td><input class="cell" type="number" step="0.5" value="'+b.dailyMealCost+'" onchange="updB('+i+',\'dailyMealCost\',this.value)"/></td>'
          + '<td class="num mono">'+(mo>0?fmt(mo,2):'—')+'</td>'
          + '<td class="num mono">'+(bt.mealM>0?fmtPct(mo,bt.mealM):'0.00%')+'</td></tr>';
      }).join('');

      return '<div class="split-2">'
        + '<section class="card"><div class="card-head"><h2>Branch Distribution</h2>'
        + '<div class="seg">'
        + [['meals','Meals'],['staff','Staff'],['gross','Gross'],['netPay','Net']].map(function(pair){ return '<button type="button" class="'+(chartMetric===pair[0]?'active':'')+'" onclick="setMetric(\''+pair[0]+'\')">'+pair[1]+'</button>'; }).join('')
        + '</div></div><div class="pie-box">'
        + (rawPie.length ? '<svg viewBox="0 0 200 200" width="190" height="190">'+pSvg+'<circle cx="100" cy="100" r="46" fill="#fff"/><text x="100" y="96" text-anchor="middle" font-size="10" fill="#64748b">Total</text><text x="100" y="114" text-anchor="middle" font-size="13" font-weight="700" fill="#0f172a">'+esc(fmtM(pSum))+'</text></svg>' : '<div style="padding:40px;color:#94a3b8;">No values</div>')
        + '<ul class="legend">'+legend+'</ul></div></section>'
        + '<section class="card"><div class="card-head"><div><h2 class="khmer">'+(both?'Meal Allowance · ':'')+'គណនាម្ហូបប្រចាំខែ</h2><p>Daily allowance × working days in month</p></div>'
        + '<label style="font-size:12px;display:flex;align-items:center;gap:6px;">Days <input class="ctrl mono" style="width:64px;text-align:center;" type="number" min="1" max="31" value="'+state.mealDays+'" onchange="setMealDays(this.value)"/></label></div>'
        + '<div class="table-wrap"><table><thead><tr class="cyan-head"><th>សាខា'+(both?' · Branch':'')+'</th><th class="num">ចំនួន</th><th class="num">ប្រចាំថ្ងៃ</th><th class="num">ប្រចាំខែ</th><th class="num">Share</th></tr></thead><tbody>'
        + mRows
        + '<tr class="cyan-total"><td>សរុប'+(both?' · Total':'')+'</td><td class="num mono">'+bt.staff+' នាក់</td><td class="num mono">'+fmt(bt.mealD,2)+'</td><td class="num mono">'+fmt(bt.mealM,2)+'</td><td class="num mono">100.00%</td></tr>'
        + '<tr style="color:#b91c1c;font-weight:600;"><td>ក្នុងម្នាក់ · ចំនាយ</td><td class="num" style="font-weight:400;color:#64748b;">Avg / staff</td><td class="num mono">'+fmt(bt.staff>0?bt.mealD/bt.staff:0,2)+'</td><td class="num mono">'+fmt(bt.staff>0?bt.mealM/bt.staff:0,2)+'</td><td></td></tr>'
        + '</tbody></table></div></section></div>';
    }

    function renderDeptsCard(dt) {
      const both = lang === 'both';
      const q = deptSearch.trim().toLowerCase();
      let items = state.departments.map(function(d, idx){ return { d: d, idx: idx }; });
      if (q) items = items.filter(function(o){ return o.d.nameKh.toLowerCase().indexOf(q)>=0 || o.d.nameEn.toLowerCase().indexOf(q)>=0; });
      if (deptSort === 'total') items.sort(function(a,b){ return deptTot(b.d) - deptTot(a.d); });
      else if (deptSort === 'staff') items.sort(function(a,b){ return num(b.d.staffCount) - num(a.d.staffCount); });
      else if (deptSort === 'name') items.sort(function(a,b){ return a.d.nameKh.localeCompare(b.d.nameKh); });
      const sortLbl = deptSort === 'default' ? 'Original Order' : deptSort === 'total' ? 'Sort: Highest Cost' : deptSort === 'staff' ? 'Sort: Most Staff' : 'Sort: Name';

      const rows = items.map(function(o) {
        const d = o.d, i = o.idx, tot = deptTot(d);
        const w = tot > 0 ? Math.max(1.5, (tot / dt.max) * 100) : 0;
        return '<tr style="border-bottom:1px dashed #cbd5e1;">'
          + '<td><input class="cell txt" value="'+esc(d.nameKh)+'" onchange="updD('+i+',\'nameKh\',this.value)"/>'
          + (both ? '<input class="cell txt" style="font-size:10px;color:#64748b;" value="'+esc(d.nameEn)+'" onchange="updD('+i+',\'nameEn\',this.value)"/>' : '')
          + '</td>'
          + '<td><div style="display:flex;align-items:center;gap:4px;"><input class="cell" style="color:#b91c1c;" type="number" step="1" value="'+d.staffCount+'" onchange="updD('+i+',\'staffCount\',this.value)"/><span class="khmer" style="font-size:10px;color:#b91c1c;">នាក់</span></div></td>'
          + '<td><input class="cell" type="number" value="'+d.baseSalary+'" onchange="updD('+i+',\'baseSalary\',this.value)"/></td>'
          + '<td><input class="cell" type="number" value="'+d.salaryRaise+'" onchange="updD('+i+',\'salaryRaise\',this.value)"/></td>'
          + '<td class="num mono" style="color:#1d4ed8;font-weight:700;">'+fmt(tot)+'</td>'
          + '<td style="min-width:220px;"><div class="bar-track">'+(w>0?'<div class="bar-fill" style="width:'+w+'%"></div>':'')+'</div></td>'
          + '<td class="num mono" style="color:#b91c1c;font-weight:700;">'+(tot>0?fmtPct(tot,dt.total):'—')+'</td>'
          + '<td class="ctr"><button type="button" class="btn-danger" onclick="delDept('+i+')" title="Delete">✕</button></td>'
          + '</tr>';
      }).join('');

      const brOpts = ['គ្រប់សាខា'].concat(state.branches.map(function(b){ return b.nameKh; }));
      return '<section class="card">'
        + '<div class="card-head"><div><h2 class="khmer">'+state.departments.length+' ផ្នែក · Department Payroll Breakdown</h2><p>'+dt.staff+' staff · '+fmt(dt.base)+' base + '+fmt(dt.raise)+' raise = '+fmt(dt.total)+'</p></div>'
        + '<div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;">'
        + '<input id="dept-search" class="ctrl" style="width:170px;" placeholder="Search department..." value="'+esc(deptSearch)+'" oninput="setDeptSearch(this.value)"/>'
        + '<select class="ctrl khmer" onchange="setBranchLabel(this.value)">'+brOpts.map(function(o){ return '<option value="'+esc(o)+'" '+(o===state.selectedBranchLabel?'selected':'')+'>'+esc(o)+'</option>'; }).join('')+'</select>'
        + '<button type="button" class="btn" onclick="cycleDeptSort()">'+sortLbl+'</button>'
        + '<button type="button" class="btn btn-primary" onclick="addDept()">+ Add Dept</button>'
        + '</div></div>'
        + '<div class="table-wrap"><table><thead><tr class="dept-head"><th>ផ្នែក</th><th class="num">បុគ្គលិក</th><th class="num">ប្រាក់ខែគោល</th><th class="num">ប្រាក់ដំឡើង</th><th class="num">សរុប</th><th class="ctr">ទំហំចំណាយ</th><th class="num">ភាគរយ</th><th></th></tr></thead><tbody>'
        + (rows || '<tr><td colspan="8" class="ctr" style="padding:24px;color:#64748b;">No matching departments</td></tr>')
        + '<tr class="total"><td>'+state.departments.length+' ផ្នែក · Total</td><td class="num mono">'+dt.staff+' នាក់</td><td class="num mono">'+fmt(dt.base)+'</td><td class="num mono">'+fmt(dt.raise)+'</td><td class="num mono" style="color:#1d4ed8;">'+fmt(dt.total)+'</td><td class="ctr" style="font-weight:400;font-size:11px;color:#64748b;">Max: '+fmt(dt.max)+'</td><td class="num mono" style="color:#b91c1c;">100.00%</td><td></td></tr>'
        + '</tbody></table></div></section>';
    }

    function renderSavedCard() {
      const rows = savedReports.map(function(s, i) {
        let st=0, gr=0, netP=0, md=0;
        s.branches.forEach(function(b){ st+=num(b.staffCount); gr+=brGross(b); md+=num(b.dailyMealCost); if(b.disbursed) netP+=brNet(b); });
        return '<tr class="'+(i%2?'alt':'')+'">'
          + '<td><strong class="khmer">'+esc(s.companyNameKh)+'</strong> <span class="mono" style="color:#64748b;margin-left:6px;">'+s.month+'/'+s.year+'</span></td>'
          + '<td style="color:#64748b;font-size:11px;">'+esc(new Date(s.updatedAt).toLocaleString())+'</td>'
          + '<td class="num mono">'+st+'</td>'
          + '<td class="num mono">'+fmt(gr)+'</td>'
          + '<td class="num mono" style="color:#15803d;font-weight:700;">'+fmt(netP)+'</td>'
          + '<td class="num mono">'+fmt(md*num(s.mealDays||30),2)+'</td>'
          + '<td class="num"><button type="button" class="btn" style="padding:4px 9px;margin-right:4px;" onclick="loadSnapshot('+i+')">Load</button><button type="button" class="btn-danger" onclick="delSnapshot('+i+')">✕</button></td>'
          + '</tr>';
      }).join('');
      return '<section class="card"><div class="card-head"><div><h2>Saved Monthly Snapshots</h2><p>Snapshots stored inside this page and synced to browser storage.</p></div>'
        + '<button type="button" class="btn btn-primary" onclick="saveSnapshot()">Save Current Month</button></div>'
        + (savedReports.length ? '<div class="table-wrap"><table><thead><tr class="dept-head"><th>Period</th><th>Saved</th><th class="num">Staff</th><th class="num">Gross</th><th class="num">Net Paid</th><th class="num">Meals</th><th class="num">Actions</th></tr></thead><tbody>'+rows+'</tbody></table></div>'
          : '<div style="padding:48px 20px;text-align:center;color:#64748b;font-size:13px;">No saved snapshots yet. Click <strong>Save Current Month</strong> to archive this sheet.</div>')
        + '</section>';
    }

    function buildClassicSheetHtml(bt, dt) {
      const logoImg = LOGO ? '<img src="'+LOGO+'" class="logo-lg" alt="logo"/>' : '';
      const bRows = state.branches.map(function(b, i) {
        return '<tr class="'+(i%2?'c-alt':'')+'">'
          + '<td class="khmer" style="font-weight:600;white-space:nowrap;">'+esc(b.nameKh)+'</td>'
          + '<td class="ctr" style="white-space:nowrap;">'+b.staffCount+' នាក់</td>'
          + '<td class="num mono">'+fmt(b.baseSalary,2)+'</td>'
          + '<td class="num mono">'+fmt(b.salaryRaise,2)+'</td>'
          + '<td class="num mono"><strong>'+fmt(brGross(b))+'</strong></td>'
          + '<td class="num mono">'+fmt(b.loan)+'</td>'
          + '<td class="num mono">'+fmt(b.absence)+'</td>'
          + '<td class="num mono">'+fmt(b.deduction)+'</td>'
          + '<td class="num mono">'+fmt(b.noAbsenceBonus)+'</td>'
          + '<td class="num mono">'+fmt(b.salesBonus)+'</td>'
          + '<td class="num mono">'+fmt(b.wrapBonus)+'</td>'
          + '<td class="num mono">'+fmt(b.accessoriesBonus)+'</td>'
          + '<td class="num mono">'+fmt(b.incentive)+'</td>'
          + '<td class="num mono"><strong>'+(b.disbursed?fmt(brNet(b)):'')+'</strong></td>'
          + DENOMS.map(function(d){ return '<td class="ctr" style="font-size:10px;white-space:nowrap;">'+(b.disbursed?b.bills[d.key]+' សន្លឹក':'')+'</td>'; }).join('')
          + '</tr>';
      }).join('');
      const pieRaw = state.branches.map(function(b){ return { name: b.nameKh, val: num(b.dailyMealCost)*state.mealDays, color: b.color }; }).filter(function(x){ return x.val>0; });
      const pSum = pieRaw.reduce(function(s,x){ return s+x.val; }, 0);
      let ang = 0;
      const pSvg = pieRaw.map(function(x){ const sw = pSum>0?(x.val/pSum)*360:0; const p='<path d="'+slicePath(85,85,78,ang,ang+sw)+'" fill="'+esc(x.color)+'" stroke="#fff" stroke-width="1.5"/>'; ang+=sw; return p; }).join('');
      const pLeg = pieRaw.map(function(x){ return '<div style="display:flex;align-items:center;gap:6px;font-size:11px;margin:4px 0;"><span class="swatch" style="background:'+esc(x.color)+'"></span><span class="khmer">'+esc(x.name)+'</span> <strong class="mono">'+((x.val/pSum)*100).toFixed(1)+'%</strong></div>'; }).join('');
      const mRows = state.branches.map(function(b,i){ return '<tr class="'+(i%2?'c-cyan-alt':'')+'"><td class="khmer">'+esc(b.nameKh)+'</td><td class="ctr">'+b.staffCount+' នាក់</td><td class="num mono">'+(b.dailyMealCost>0?fmt(b.dailyMealCost,2):'$ -')+'</td><td class="num mono">'+(b.dailyMealCost>0?fmt(b.dailyMealCost*state.mealDays,2):'$ -')+'</td></tr>'; }).join('');
      const dRows = state.departments.map(function(d){
        const tot = deptTot(d), w = tot>0 ? Math.max(1.5,(tot/dt.max)*100) : 0;
        return '<tr><td class="khmer" style="font-weight:500;">'+esc(d.nameKh)+'</td><td class="ctr" style="color:#b91c1c;">'+d.staffCount+' នាក់</td><td class="num mono">'+fmt(d.baseSalary)+'</td><td class="num mono">'+fmt(d.salaryRaise)+'</td><td class="num mono" style="color:#1d4ed8;font-weight:700;">'+fmt(tot)+'</td><td>'+(w>0?'<div class="bar-fill" style="height:14px;width:'+w+'%"></div>':'')+'</td><td class="num mono" style="color:#b91c1c;font-weight:700;">'+(tot>0?fmtPct(tot,dt.total):'')+'</td></tr>';
      }).join('');

      return '<div class="print-sheet"><div style="min-width:1100px;">'
        + '<div style="display:flex;align-items:center;justify-content:space-between;gap:16px;margin-bottom:14px;">'
        + '<div style="display:flex;align-items:center;gap:10px;font-size:11px;" class="mono">'+logoImg+'<div><div>'+fmtDate(state.startDate)+'</div><div>'+fmtDate(state.endDate)+'</div></div></div>'
        + '<h1 class="gold-title khmer">'+esc(state.companyNameKh)+' '+esc(state.reportTitleTop)+state.month+' ឆ្នាំ '+state.year+'</h1>'
        + '<div style="text-align:right;font-size:11px;"><div style="color:#1d4ed8;font-weight:700;text-decoration:underline;">HR-PAYROLL</div><div style="color:#64748b;">'+state.mealDays+' days · '+bt.staff+' staff</div></div></div>'
        + '<table class="classic"><thead><tr>'
        + '<th class="c-green">សាខា</th><th class="c-green ctr">ចំនួនបុគ្គលិក</th><th class="c-green num">ប្រាក់ខែគោល</th><th class="c-green num">តម្លើង</th><th class="c-green num">សរុប</th><th class="c-green num">ខ្ចីលុយ</th><th class="c-green num">អវត្តមាន</th><th class="c-green num">កាត់</th><th class="c-green num">មិនឈប់</th><th class="c-green num">លក់</th><th class="c-green num">អ៊ុត</th><th class="c-green num">សម្ភារ</th><th class="c-green num">លើកទឹកចិត្ត</th><th class="c-green num">ប្រាក់ត្រូវបើក</th>'
        + DENOMS.map(function(d){ return '<th class="c-bill ctr">'+d.label+'</th>'; }).join('')
        + '</tr></thead><tbody>'+bRows
        + '<tr class="c-tot"><td class="khmer">សរុប</td><td class="ctr">'+bt.staff+' នាក់</td><td class="num mono">'+fmt(bt.base)+'</td><td class="num mono">'+fmt(bt.raise)+'</td><td class="num mono">'+fmt(bt.gross)+'</td><td class="num mono">'+fmt(bt.loan)+'</td><td class="num mono">'+fmt(bt.absence)+'</td><td class="num mono">'+fmt(bt.deduct)+'</td><td class="num mono">'+fmt(bt.noAbs)+'</td><td class="num mono">'+fmt(bt.sales)+'</td><td class="num mono">'+fmt(bt.wrap)+'</td><td class="num mono">'+fmt(bt.acc)+'</td><td class="num mono">'+fmt(bt.inc)+'</td><td class="num mono">'+fmt(bt.netPaid)+'</td>'
        + DENOMS.map(function(d){ return '<td class="ctr" style="font-size:10px;">'+bt.bills[d.key]+' សន្លឹក</td>'; }).join('')
        + '</tr></tbody></table>'
        + '<div style="display:grid;grid-template-columns:5fr 7fr;gap:24px;align-items:center;margin:20px 0;">'
        + '<div style="display:flex;align-items:center;justify-content:center;gap:16px;"><svg viewBox="0 0 170 170" width="160" height="160">'+pSvg+'</svg><div>'+pLeg+'</div></div>'
        + '<div><div style="text-align:right;font-size:11px;margin-bottom:3px;" class="mono">'+state.mealDays+' days</div>'
        + '<table class="classic"><thead><tr><th class="c-cyan">គណនាម្ហូប</th><th class="c-cyan ctr">ចំនួន</th><th class="c-cyan num">ប្រចាំថ្ងៃ</th><th class="c-cyan num">ប្រចាំខែ</th></tr></thead><tbody>'+mRows
        + '<tr style="font-weight:700;background:#f8fafc;"><td class="khmer">សរុប</td><td class="ctr">'+bt.staff+' នាក់</td><td class="num mono">'+fmt(bt.mealD,2)+'</td><td class="num mono">'+fmt(bt.mealM,2)+'</td></tr>'
        + '<tr style="font-weight:700;color:#b91c1c;background:#e0f7fa;"><td class="khmer">ក្នុងម្នាក់</td><td class="ctr khmer">ចំនាយ</td><td class="num mono">'+fmt(bt.staff>0?bt.mealD/bt.staff:0,2)+'</td><td class="num mono">'+fmt(bt.staff>0?bt.mealM/bt.staff:0,2)+'</td></tr>'
        + '</tbody></table></div></div>'
        + '<div class="dept-frame"><div class="dept-frame-head">'
        + '<div style="padding:8px 18px;border-right:1px solid #0f172a;">'+logoImg+'</div>'
        + '<h2 class="gold-title khmer">'+esc(state.companyNameKh)+esc(state.selectedBranchLabel)+' '+esc(state.reportTitleDept)+state.month+' ឆ្នាំ '+state.year+'</h2>'
        + '<div style="padding:8px 22px;border-left:1px solid #0f172a;text-align:center;"><strong class="khmer">សាខា</strong><div class="khmer" style="font-size:11px;">'+esc(state.selectedBranchLabel)+'</div></div></div>'
        + '<div style="display:grid;grid-template-columns:2fr 1fr 1fr 1fr 1fr 6fr;border-bottom:1px solid #0f172a;font-size:12px;font-weight:700;text-align:center;" class="mono">'
        + '<div style="padding:5px;border-right:1px solid #0f172a;" class="khmer">'+state.departments.length+' ផ្នែក</div>'
        + '<div style="padding:5px;border-right:1px solid #0f172a;">'+dt.staff+' នាក់</div>'
        + '<div style="padding:5px;border-right:1px solid #0f172a;">'+fmt(dt.base)+'</div>'
        + '<div style="padding:5px;border-right:1px solid #0f172a;">'+fmt(dt.raise)+'</div>'
        + '<div style="padding:5px;border-right:1px solid #0f172a;">'+fmt(dt.total)+'</div>'
        + '<div></div></div>'
        + '<table class="classic-dashed"><thead><tr style="color:#1d4ed8;" class="khmer">'
        + '<th style="width:18%;">ផ្នែក</th><th class="ctr" style="width:8%;">បុគ្គលិក</th><th class="num" style="width:10%;">ប្រាក់ខែគោល</th><th class="num" style="width:9%;">ប្រាក់ដំឡើង</th><th class="num" style="width:9%;">សរុប</th><th class="ctr" style="width:38%;">ទំហំចំណាយ</th><th class="num" style="width:8%;">ភាគរយ</th>'
        + '</tr></thead><tbody>'+dRows+'</tbody></table></div></div></div>';
    }

    function render() {
      const { bt, dt } = calcTotals();
      const logoSm = LOGO ? '<img src="'+LOGO+'" class="logo" alt="logo"/>' : '';
      document.getElementById('brand-btn').innerHTML = logoSm + '<span class="khmer">គ្នាយើង HR</span>';

      const navList = [
        ['overview', 'Overview'],
        ['branches', 'Branches'],
        ['bills', 'Cash Bills'],
        ['meals', 'Meals'],
        ['departments', 'Departments'],
        ['print', 'Print Sheet'],
        ['saved', 'Saved (' + savedReports.length + ')']
      ];
      document.getElementById('nav-tabs').innerHTML = navList.map(function(it){
        return '<button type="button" class="'+(activeTab===it[0]?'active':'')+'" onclick="setTab(\''+it[0]+'\')">'+it[1]+'</button>';
      }).join('');

      const metaBar = '<section class="meta-bar"><div>'
        + '<div class="meta-kicker">HR Payroll All-in-One Form · <span class="mono">'+fmtDate(state.startDate)+' – '+fmtDate(state.endDate)+'</span> · '+state.branches.length+' branches · '+state.departments.length+' departments</div>'
        + '<h1 class="meta-title khmer">'+esc(state.companyNameKh)+' · '+esc(state.reportTitleTop)+state.month+' ឆ្នាំ '+state.year+'</h1>'
        + '</div><div class="meta-controls">'
        + '<select class="ctrl" onchange="setMonth(this.value)">'+Array.from({length:12},function(_,i){return i+1;}).map(function(m){ return '<option value="'+m+'" '+(m===state.month?'selected':'')+'>Month '+m+'</option>'; }).join('')+'</select>'
        + '<input class="ctrl mono" style="width:76px;" type="number" min="2020" max="2040" value="'+state.year+'" onchange="setYear(this.value)"/>'
        + '<div class="seg"><button type="button" class="'+(lang==='km'?'active':'')+'" onclick="setLang(\'km\')">ខ្មែរ</button><button type="button" class="'+(lang==='both'?'active':'')+'" onclick="setLang(\'both\')">ខ្មែរ + EN</button></div>'
        + '<button type="button" class="btn" onclick="saveSnapshot()">Save Snapshot</button>'
        + '<button type="button" class="btn" onclick="resetDefault()">Reset</button>'
        + '</div></section>';

      const kpi = '<section class="kpi-grid">'
        + '<div class="kpi"><div class="kpi-label">Total Staff · <span class="khmer">បុគ្គលិក</span></div><div class="kpi-val mono">'+bt.staff+' <span class="khmer" style="font-size:13px;font-weight:400;color:#64748b;">នាក់</span></div><div class="kpi-sub">'+(bt.staff===dt.staff?'Matches '+state.departments.length+' departments':'Dept sum: '+dt.staff)+'</div></div>'
        + '<div class="kpi"><div class="kpi-label">Gross Salary · <span class="khmer">សរុប</span></div><div class="kpi-val mono">'+fmt(bt.gross)+'</div><div class="kpi-sub mono">'+fmt(bt.base)+' base + '+fmt(bt.raise)+' raise</div></div>'
        + '<div class="kpi"><div class="kpi-label">Net Payout · <span class="khmer">ប្រាក់ត្រូវបើក</span></div><div class="kpi-val mono" style="color:#15803d;">'+fmt(bt.netPaid)+'</div><div class="kpi-sub">'+bt.paidCount+' of '+state.branches.length+' branches paid</div></div>'
        + '<div class="kpi"><div class="kpi-label">Monthly Meals · <span class="khmer">គណនាម្ហូប</span></div><div class="kpi-val mono">'+fmt(bt.mealM,2)+'</div><div class="kpi-sub mono">'+fmt(bt.staff>0?bt.mealM/bt.staff:0,2)+' / staff ('+state.mealDays+'d)</div></div>'
        + '</section>';

      let body = '';
      if (activeTab === 'overview') {
        body = kpi + renderSalaryCard(bt) + renderBillsCard(bt) + renderMealsCard(bt) + renderDeptsCard(dt);
      } else if (activeTab === 'branches') {
        body = kpi + renderSalaryCard(bt);
      } else if (activeTab === 'bills') {
        body = kpi + renderBillsCard(bt);
      } else if (activeTab === 'meals') {
        body = kpi + renderMealsCard(bt);
      } else if (activeTab === 'departments') {
        body = kpi + renderDeptsCard(dt);
      } else if (activeTab === 'print') {
        body = buildClassicSheetHtml(bt, dt);
      } else if (activeTab === 'saved') {
        body = renderSavedCard();
      }

      document.getElementById('screen-view').innerHTML = metaBar + body;
      document.getElementById('print-all-container').innerHTML = buildClassicSheetHtml(bt, dt);
      document.getElementById('footer').innerHTML = '<span class="khmer">'+esc(state.companyNameKh)+' · '+esc(state.companyNameEn)+'</span><span>Single-page offline HR form with all tabs · Autosaves in browser storage</span>';
    }

    render();
  </script>
@endsection
