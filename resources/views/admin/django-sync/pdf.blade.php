<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Liste des bénéficiaires</title>
    <style>
        @page { margin: 28px 30px; }
        body {
            font-family: DejaVu Sans, sans-serif;
            font-size: 10px;
            color: #1e293b;
        }
        .header {
            border-bottom: 3px solid #7c3aed;
            padding-bottom: 10px;
            margin-bottom: 14px;
        }
        .header h1 {
            margin: 0 0 4px 0;
            font-size: 18px;
            color: #1e3a5f;
        }
        .header .sub {
            font-size: 10px;
            color: #64748b;
        }
        .resume {
            width: 100%;
            margin-bottom: 14px;
            border-collapse: separate;
            border-spacing: 6px 0;
        }
        .resume td {
            width: 33.33%;
            padding: 8px 10px;
            border-radius: 6px;
            text-align: center;
        }
        .resume .val { font-size: 16px; font-weight: bold; }
        .resume .lbl { font-size: 9px; color: #64748b; }
        .r-total { background: #ede9fe; }
        .r-total .val { color: #7c3aed; }
        .r-avec { background: #dcfce7; }
        .r-avec .val { color: #16a34a; }
        .r-sans { background: #fef3c7; }
        .r-sans .val { color: #b45309; }

        table.liste {
            width: 100%;
            border-collapse: collapse;
        }
        table.liste thead th {
            background: #1e3a5f;
            color: #ffffff;
            font-size: 9px;
            text-transform: uppercase;
            padding: 7px 8px;
            text-align: left;
        }
        table.liste tbody td {
            padding: 6px 8px;
            border-bottom: 1px solid #e2e8f0;
            vertical-align: middle;
        }
        table.liste tbody tr:nth-child(even) td { background: #f8fafc; }
        .num { width: 28px; text-align: center; color: #64748b; }
        .nom { font-weight: bold; color: #1e3a5f; }
        .badge-avec {
            background: #dcfce7;
            color: #15803d;
            padding: 2px 7px;
            border-radius: 4px;
            font-weight: bold;
            font-size: 9px;
        }
        .badge-sans {
            background: #fef3c7;
            color: #92400e;
            padding: 2px 7px;
            border-radius: 4px;
            font-weight: bold;
            font-size: 9px;
        }
        .vide {
            text-align: center;
            color: #94a3b8;
            padding: 30px;
        }
        .footer {
            position: fixed;
            bottom: -10px;
            left: 0; right: 0;
            text-align: center;
            font-size: 8px;
            color: #94a3b8;
        }
    </style>
</head>
<body>

    <div class="header">
        <h1>Liste des bénéficiaires — {{ $titreFiltre }}</h1>
        <div class="sub">
            Eden Group · Généré le {{ $genereLe }} · Trié du plus récent au plus ancien
        </div>
    </div>

    <table class="resume">
        <tr>
            <td class="r-total">
                <div class="val">{{ $total }}</div>
                <div class="lbl">Bénéficiaire(s) listé(s)</div>
            </td>
            <td class="r-avec">
                <div class="val">{{ $totalAvec }}</div>
                <div class="lbl">Avec lot(s)</div>
            </td>
            <td class="r-sans">
                <div class="val">{{ $totalSans }}</div>
                <div class="lbl">Sans lot</div>
            </td>
        </tr>
    </table>

    @if($lignes->isEmpty())
        <div class="vide">Aucun bénéficiaire pour ce filtre.</div>
    @else
        <table class="liste">
            <thead>
                <tr>
                    <th class="num">#</th>
                    <th>Nom</th>
                    <th>Téléphone</th>
                    <th>Date de création</th>
                    <th>Lots</th>
                </tr>
            </thead>
            <tbody>
                @foreach($lignes as $i => $l)
                    <tr>
                        <td class="num">{{ $i + 1 }}</td>
                        <td class="nom">{{ $l['nom'] }}</td>
                        <td>{{ $l['telephone'] ?: '—' }}</td>
                        <td>{{ $l['created_at'] ?: '—' }}</td>
                        <td>
                            @if($l['a_des_lots'])
                                <span class="badge-avec">Avec lot(s) : {{ $l['nb_lots'] }}</span>
                            @else
                                <span class="badge-sans">Sans lot</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <div class="footer">
        Eden Group — Liste des bénéficiaires — {{ $genereLe }}
    </div>

</body>
</html>