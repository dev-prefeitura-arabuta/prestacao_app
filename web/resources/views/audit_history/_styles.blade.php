    <style>
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
            background-color: #f8fafc;
            color: #1e293b;
            min-height: 100vh;
        }
        .app-layout {
            display: flex;
            min-height: 100vh;
            width: 100%;
        }
        .main-wrapper {
            flex: 1;
            display: flex;
            flex-direction: column;
            min-width: 0;
            width: 100%;
        }
        .container {
            width: 100%;
            max-width: 100%;
            padding: 1.75rem 2rem;
        }
        .page-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 1rem;
            margin-bottom: 1.5rem;
        }
        .page-header h1 {
            font-size: 1.5rem;
            color: #0f172a;
        }
        .page-header p {
            color: #64748b;
            font-size: 0.9rem;
            margin-top: 0.25rem;
        }
        .card {
            background: #ffffff;
            border-radius: 12px;
            border: 1px solid #e2e8f0;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.05);
            width: 100%;
            overflow: hidden;
        }
        .table-responsive {
            width: 100%;
            overflow-x: auto;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            text-align: left;
        }
        thead th {
            background-color: #f8fafc;
            color: #475569;
            font-size: 0.78rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            padding: 0.9rem 1.5rem;
            border-bottom: 1px solid #e2e8f0;
            user-select: none;
        }
        thead th.sortable {
            cursor: pointer;
            transition: background-color 0.15s ease, color 0.15s ease;
        }
        thead th.sortable:hover {
            background-color: #f1f5f9;
            color: #0f172a;
        }
        thead th.sortable .sort-indicator {
            display: inline-block;
            margin-left: 0.35rem;
            font-size: 0.75rem;
            color: #94a3b8;
        }
        thead th.sortable.sort-asc .sort-indicator,
        thead th.sortable.sort-desc .sort-indicator {
            color: #dd4814;
            font-weight: 800;
        }
        tbody td {
            padding: 1rem 1.5rem;
            border-bottom: 1px solid #f1f5f9;
            font-size: 0.9rem;
            color: #334155;
        }
        tbody tr:hover {
            background-color: #f8fafc;
        }
        .empty-state {
            padding: 2.5rem;
            text-align: center;
            color: #64748b;
        }

        @media (max-width: 768px) {
            .app-layout {
                flex-direction: column;
            }
            .container {
                padding: 1.25rem 1rem;
            }
        }
        .toolbar {
            display: flex;
            gap: 0.75rem;
            align-items: center;
            flex-wrap: wrap;
        }
        .search-input {
            padding: 0.6rem 0.9rem;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            font-size: 0.9rem;
            min-width: 260px;
            max-width: 100%;
        }
        .search-input:focus {
            outline: none;
            border-color: #dd4814;
        }
        tbody tr.row-link {
            cursor: pointer;
        }
        .acc-link {
            color: #dd4814;
            font-weight: 600;
            text-decoration: none;
        }
        .acc-link:hover {
            text-decoration: underline;
        }
        .badge {
            display: inline-block;
            padding: 0.15rem 0.55rem;
            border-radius: 999px;
            font-size: 0.75rem;
            font-weight: 700;
            background: #f1f5f9;
            color: #475569;
        }
        .badge-deleted {
            background: #fee2e2;
            color: #b91c1c;
            margin-left: 0.4rem;
        }
        .muted {
            color: #64748b;
            font-size: 0.82rem;
        }
        .back-link {
            color: #475569;
            text-decoration: none;
            font-size: 0.88rem;
            font-weight: 600;
        }
        .back-link:hover {
            color: #dd4814;
        }
        .btn-outline {
            display: inline-block;
            padding: 0.55rem 1rem;
            border: 1px solid #dd4814;
            border-radius: 8px;
            color: #dd4814;
            font-weight: 600;
            font-size: 0.88rem;
            text-decoration: none;
        }
        .btn-outline:hover {
            background: #dd4814;
            color: #fff;
        }

        @media (max-width: 768px) {
            .search-input {
                min-width: 0;
                width: 100%;
            }
        }
    </style>
