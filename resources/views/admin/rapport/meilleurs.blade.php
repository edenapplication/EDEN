<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Meilleurs par catégorie</title>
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
            font-size: 9px;
            color: #64748b;
        }
        .cat {
            margin-bottom: 20px;
        }
        .cat-titre {
            background: #1e3a5f;
            color: #ffffff;
            padding: 7px 10px;
            font-size: 12px;
            font-weight: bold;
            page-break-after: avoid;
        }
        .cat-titre .meta {
            float: right;
            font-size: 9px;
            font-weight: normal;
            color: #cbd5e1;
        }
        table.classement {
            width: 100%;
            border-collapse: collapse;
        }
        table.classement thead th {
            background: #f1f5f9;
            color: #1e3a5f;
            font-size: 9px;
            text-transform: uppercase;
            padding: 6px 8px;
            text-align: left;
            border-bottom: 2px solid #e2e8f0;
        }
        table.classement tbody td {
            padding: 6px 8px;
            border-bottom: 1px solid #e2e8f0;
            vertical-align: middle;
        }
        table.classement tbody tr:nth-child(even) td { background: #f8fafc; }
        .rang {
            width: 34px;
            text-align: center;
        }
        .badge-rang {
            display: inline-block;
            width: 20px;
            padding: 3px 0;
            border-radius: 10px;
            background: #e2e8f0;
            color: #475569;
            font-weight: bold;
            font-size: 9px;
            text-align: center;
        }
        .r1 { background: #f59e0b; color: #ffffff; }
        .r2 { background: #94a3b8; color: #ffffff; }
        .r3 { background: #b45309; color: #ffffff; }
        .nom { font-weight: bold; color: #1e3a5f; }
        .nb { width: 80px; text-align: center; font-weight: bold; color: #7c3aed; font-size: 11px; }
        .pct { width: 55px; text-align: right; color: #64748b; }
        .barre-cell { width: 130px; }
        .barre-fond { background: #ede9fe; height: 7px; width: 100%; }
        .barre { background: #7c3aed; height: 7px; }
        .note {
            margin-top: 4px;
            font-size: 8px;
            color: #94a3b8;
            font-style: italic;
        }
        .vide {
            text-align: center;
            color: #94a3b8;
            padding: 14px;
            border: 1px solid #e2e8f0;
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
        <h1>Meilleurs par catégorie</h1>
        <div class="sub">
            Eden Group · Généré le {{ $genereLe }} · {{ $totalDossiers }} dossier(s) analysé(s)
            @if($top > 0) · Top {{ $top }} par catégorie @else · Classement complet @endif
            @if($periode) · {{ $periode }} @endif
        </div>
    </div>

    @foreach($resultats as $cat)
        <div class="cat">
            <div class="cat-titre">
                {{ $cat['label'] }}
                <span class="meta">
                    {{ $cat['nb_entites'] }} {{ $cat['nb_entites'] > 1 ? 'résultats' : 'résultat' }}
                </span>
            </div>

            @if(empty($cat['lignes']))
                <div class="vide">Aucune donnée pour cette catégorie.</div>
            @else
                <table class="classement">
                    <thead>
                        <tr>
                            <th class="rang">Rang</th>
                            <th>Nom</th>
                            <th style="text-align:center;">Dossiers</th>
                            <th style="text-align:right;">Part</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($cat['lignes'] as $l)
                            @php
                                $pct   = $totalDossiers > 0 ? round(($l['nb'] / $totalDossiers) * 100) : 0;
                                $barre = $cat['max'] > 0 ? round(($l['nb'] / $cat['max']) * 100) : 0;
                            @endphp
                            <tr>
                                <td class="rang">
                                    <span class="badge-rang {{ $l['rang'] <= 3 ? 'r' . $l['rang'] : '' }}">{{ $l['rang'] }}</span>
                                </td>
                                <td class="nom">{{ mb_strtoupper($l['nom'], 'UTF-8') }}</td>
                                <td class="nb">{{ $l['nb'] }}</td>
                                <td class="pct">{{ $pct }}%</td>
                                <td class="barre-cell">
                                    <div class="barre-fond"><div class="barre" style="width: {{ $barre }}%;"></div></div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif

            @if($top > 0 && $cat['nb_entites'] > count($cat['lignes']))
                <div class="note">
                    Top {{ $top }} affiché sur {{ $cat['nb_entites'] }}.
                </div>
            @endif
            @if($cat['sans'] > 0)
                <div class="note">
                    {{ $cat['sans'] }} dossier(s) sans {{ mb_strtolower($cat['label'], 'UTF-8') }} renseigné.
                </div>
            @endif
            @if(in_array($cat['cle'], ['site', 'tf', 'sexe']))
                <div class="note">
                    @if($cat['cle'] === 'sexe')
                        Un dossier ayant des bénéficiaires des deux sexes est compté dans chacun.
                    @else
                        Basé sur les affectations actives ; un dossier affecté à plusieurs {{ $cat['cle'] === 'tf' ? 'TF' : 'sites' }} est compté dans chacun.
                    @endif
                </div>
            @endif
        </div>
    @endforeach

    <div class="footer">
        Eden Group — Meilleurs par catégorie — {{ $genereLe }}
    </div>

</body>
</html>