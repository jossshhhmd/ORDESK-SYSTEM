<?php require __DIR__.'/../../helpers/audit_personnel.php'; ?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>
        * {
            box-sizing: border-box;
            font-family: Arial, sans-serif !important;
            letter-spacing: normal !important;
        }

        body {
            margin: 0;
            background: linear-gradient(135deg, #f8fbff 0%, #eef4ff 100%);
            color: #17233c;
        }

        .main {
            margin-left: 260px;
            padding: 30px;
        }

        .topbar {
            background: white;
            border: 1px solid #e1e8f7;
            border-radius: 22px;
            padding: 26px 28px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.06);
            margin-bottom: 18px;
        }

        .topbar h1 {
            margin: 0;
            color: #244a95;
            font-size: 32px;
            font-weight: 700;
        }

        .topbar p {
            margin: 9px 0 0;
            color: #667085;
            font-weight: 600;
            line-height: 1.45;
        }

        .grid {
            display: grid;
            grid-template-columns: minmax(0, 1fr) 380px;
            gap: 18px;
        }

        .card {
            background: #fff;
            border: 1px solid #e1e8f7;
            border-radius: 22px;
            padding: 24px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.06);
            margin-bottom: 18px;
        }

        .card h2 {
            margin: 0 0 8px;
            color: #244a95;
            font-size: 22px;
            font-weight: 700;
        }

        .card p {
            margin: 0 0 18px;
            color: #667085;
            font-weight: 600;
            line-height: 1.45;
        }

        label {
            display: block;
            color: #344054;
            font-size: 12px;
            font-weight: 800;
            margin-bottom: 7px;
        }

        input {
            width: 100%;
            border: 1px solid #d5dce8;
            border-radius: 12px;
            padding: 12px 13px;
            outline: none;
            background: white;
            color: #111827;
            font-size: 14px;
        }

        input:focus {
            border-color: #2e5dbd;
            box-shadow: 0 0 0 3px rgba(46,93,189,.12);
        }

        .form-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 14px;
        }

        .form-row {
            margin-bottom: 14px;
        }

        .btn {
            border: none;
            border-radius: 12px;
            padding: 12px 16px;
            cursor: pointer;
            font-weight: 800;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            white-space: nowrap;
            font-size: 13px;
        }

        .btn-primary {
            background: linear-gradient(135deg, #2e5dbd, #244a95);
            color: white;
        }

        .btn-light {
            background: #eef3fb;
            color: #244a95;
        }

        .message,
        .error {
            border-radius: 16px;
            padding: 14px 18px;
            margin-bottom: 16px;
            font-weight: 800;
            border: 1px solid transparent;
        }

        .message {
            background: #e8f8ed;
            color: #147a32;
            border-color: #bfe8ca;
        }

        .error {
            background: #ffe5e5;
            color: #b00020;
            border-color: #ffcaca;
        }

        .profile-summary {
            text-align: center;
        }

        .big-avatar {
            width: 88px;
            height: 88px;
            border-radius: 28px;
            margin: 0 auto 16px;
            background: linear-gradient(135deg, #2e5dbd, #244a95);
            color: white;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 34px;
            font-weight: 900;
        }

        .profile-summary h3 {
            margin: 0;
            color: #0b2453;
            font-size: 20px;
            font-weight: 800;
        }

        .profile-summary small {
            display: block;
            margin-top: 7px;
            color: #667085;
            font-weight: 700;
            line-height: 1.35;
        }

        .info-list {
            display: grid;
            gap: 10px;
            margin-top: 20px;
            text-align: left;
        }

        .info-item {
            border: 1px solid #e1e8f7;
            background: #fbfdff;
            border-radius: 14px;
            padding: 12px;
        }

        .info-item span {
            display: block;
            color: #667085;
            font-size: 11px;
            font-weight: 800;
            text-transform: uppercase;
            margin-bottom: 5px;
        }

        .info-item b {
            color: #244a95;
            font-size: 14px;
        }

        .hint {
            background: #f8fbff;
            border: 1px solid #e1e8f7;
            border-radius: 14px;
            padding: 13px 14px;
            color: #667085;
            font-size: 13px;
            font-weight: 600;
            line-height: 1.45;
        }

        @media (max-width: 900px) {
            .grid,
            .form-grid {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 760px) {
            .main {
                margin-left: 0;
                padding: 18px;
            }

            .topbar h1 {
                font-size: 27px;
            }
        }
    .personnel-jd {margin:20px 0;overflow-wrap:anywhere}
    .personnel-jd li {margin:10px 0;line-height:1.6}
    .personnel-duties {display:grid;gap:12px}
    .personnel-duties article {padding:16px;background:#f5f8fc;border:1px solid #dce5ef;border-radius:12px}
    .personnel-duty {white-space:pre-wrap;line-height:1.6}
    .personnel-duties p {margin:8px 0;line-height:1.5}
    </style></head><body><main class="main"><section><?php echo aper_employee_profile_html(['position'=>'Audit Clerk (Internal)','employee_code'=>'TEST-2691']);echo aper_employee_profile_html(['position'=>'Audit Staff','employee_code'=>'LEGACY-TEST']); ?></section></main></body></html>