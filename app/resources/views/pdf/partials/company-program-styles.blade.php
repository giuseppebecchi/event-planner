@font-face { font-family:PdfCinzel; src:url("{{ $company['pdf_fonts']['heading'] }}") format("truetype"); font-weight:normal; }
@font-face { font-family:PdfScript; src:url("{{ $company['pdf_fonts']['script'] }}") format("truetype"); font-weight:normal; }
@font-face { font-family:PdfBody; src:url("{{ $company['pdf_fonts']['body'] }}") format("truetype"); font-weight:normal; }
@font-face { font-family:PdfBody; src:url("{{ $company['pdf_fonts']['body_bold'] }}") format("truetype"); font-weight:bold; }
@page { margin:98px 52px 160px; background-color:{{ $company['pdf_palette']['paper'] }}; }
body { margin:0; font-family:PdfBody,serif; font-size:14px; line-height:19px; color:{{ $company['pdf_palette']['ink'] }}; }
.pdf-paper { position:fixed; top:-98px; bottom:-160px; left:-52px; right:-52px; background:{{ $company['pdf_palette']['paper'] }}; z-index:-1000; }
h1,h2,h3 { font-family:PdfCinzel,serif; font-weight:normal; color:{{ $company['pdf_palette']['primary'] }}; }
h1 { font-size:20px; line-height:28px; letter-spacing:1.4px; margin:0 0 8px; }
h2 { font-size:17px; line-height:24px; letter-spacing:.7px; margin:0 0 6px; }
h3 { font-size:12px; line-height:18px; letter-spacing:.6px; margin:14px 0 5px; page-break-after:avoid; }
p { margin:0 0 8px; }
a { color:{{ $company['pdf_palette']['primary'] }}; text-decoration:none; }
.company-header { position:fixed; top:-78px; left:0; right:0; height:60px; border-bottom:1px solid {{ $company['pdf_palette']['line'] }}; z-index:100; }
.company-header table { width:100%; border-collapse:collapse; }
.company-logo-cell { width:70px; vertical-align:middle; }
.company-logo { max-width:55px; max-height:54px; }
.company-identity { vertical-align:middle; text-align:right; }
.company-name { font-family:PdfScript,serif; font-size:20px; line-height:25px; color:{{ $company['pdf_palette']['primary'] }}; }
.company-address { font-size:10px; line-height:13px; white-space:pre-line; }
.company-footer { position:fixed; bottom:-140px; left:0; right:0; height:118px; border-top:1px solid {{ $company['pdf_palette']['line'] }}; padding-top:10px; font-size:10px; line-height:13px; text-align:center; }
.company-contacts { font-size:12px; line-height:16px; color:{{ $company['pdf_palette']['primary'] }}; }
.company-note { margin-top:6px; white-space:pre-line; }
.company-socials { margin-top:5px; font-family:PdfCinzel,serif; font-size:8px; }
.company-socials a { margin:0 6px; }
.company-page { margin-top:7px; font-family:PdfCinzel,serif; font-size:8px; letter-spacing:1px; color:{{ $company['pdf_palette']['accent'] }}; }
.company-page:after { content:counter(page); }
.company-generated { margin-top:3px; font-size:8px; line-height:11px; color:{{ $company['pdf_palette']['accent'] }}; }
.journey-header { margin-bottom:24px; text-align:center; }
.journey-art { margin:0 -12px 12px; }
.journey-art img { width:100%; height:auto; }
.journey-script { font-family:PdfScript,serif; font-size:38px; font-weight:normal; line-height:50px; color:{{ $company['pdf_palette']['primary'] }}; margin:0 0 6px; }
.meta { font-size:13px; margin-top:4px; }
.journey-rule { width:58px; border-top:1px solid {{ $company['pdf_palette']['accent'] }}; margin:16px auto 0; }
.program { margin-top:12px; }
.program ul,.program ol { padding-left:18px; margin:6px 0 12px; }
.program li { margin-bottom:6px; }
.notes-label,.label { font-family:PdfCinzel,serif; font-size:9px; letter-spacing:1px; color:{{ $company['pdf_palette']['accent'] }}; }
.notes { font-size:13px; margin:5px 0 12px; }
.generated { margin-top:22px; font-size:9px; color:{{ $company['pdf_palette']['accent'] }}; }
.event-heading { page-break-inside:avoid; }
.appointment-title { font-size:25px; line-height:34px; letter-spacing:.8px; border-left:3px solid {{ $company['pdf_palette']['accent'] }}; padding-left:12px; margin:0 0 14px; }
.appointment-schedule { width:100%; border-collapse:collapse; margin:0 0 16px; border-top:1px solid {{ $company['pdf_palette']['line'] }}; border-bottom:1px solid {{ $company['pdf_palette']['line'] }}; }
.appointment-schedule td { padding:9px 0; vertical-align:top; }
.appointment-date-cell { width:57%; }
.appointment-schedule .appointment-time-cell { width:43%; padding-left:16px; border-left:1px solid {{ $company['pdf_palette']['line'] }}; }
.schedule-label { font-family:PdfCinzel,serif; font-size:9px; line-height:14px; letter-spacing:1px; color:{{ $company['pdf_palette']['primary'] }}; }
.schedule-date { font-family:PdfBody,serif; font-size:18px; line-height:25px; font-weight:bold; color:{{ $company['pdf_palette']['primary'] }}; margin-top:4px; }
.schedule-time { font-family:PdfBody,serif; font-size:21px; line-height:27px; font-weight:bold; color:{{ $company['pdf_palette']['primary'] }}; margin-top:4px; }
.schedule-until { font-size:15px; line-height:22px; }
