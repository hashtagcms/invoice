@php($margins = $invoice->margins())
@php($fontCss = $invoice->font() ? "'" . preg_replace('/[^A-Za-z0-9 _-]/', '', $invoice->font()) . "', " : '')
@page { margin: {{ $margins['top'] ?? '0' }} {{ $margins['right'] ?? '0' }} {{ $margins['bottom'] ?? '0' }} {{ $margins['left'] ?? '0' }}; }
body { font-family: {!! $fontCss !!}sans-serif; font-size: 12px; color: #1f2937; margin: 0; }
h1 { font-size: 26px; margin: 0 0 4px 0; }
table { width: 100%; border-collapse: collapse; }
td, th { vertical-align: top; }
.right { text-align: right; }
.muted { color: #6b7280; }
.header td { padding-bottom: 18px; }
.party { line-height: 1.5; }
.party-heading { font-size: 10px; text-transform: uppercase; letter-spacing: 1px; color: #6b7280; margin-bottom: 4px; }
.party-name { font-weight: bold; }
.meta td { padding: 2px 0; }
.items { margin-top: 22px; }
.items th { background: #f3f4f6; padding: 8px 6px; font-size: 11px; text-transform: uppercase; border-bottom: 1px solid #d1d5db; }
.items td { padding: 8px 6px; border-bottom: 1px solid #e5e7eb; }
.item-desc { color: #6b7280; font-size: 11px; }
.totals { margin-top: 14px; width: 45%; margin-left: 55%; }
.totals td { padding: 4px 6px; }
.totals .grand td { border-top: 2px solid #1f2937; font-weight: bold; font-size: 14px; padding-top: 8px; }
.block { margin-top: 24px; line-height: 1.5; }
.block-heading { font-weight: bold; margin-bottom: 2px; }
.footer { margin-top: 30px; text-align: center; color: #6b7280; font-size: 10px; }
.logo { max-height: 60px; margin-bottom: 8px; }
