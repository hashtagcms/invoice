@extends(htcms_admin_config('theme').'.index')

@section('content')

    <title-bar data-title="New Invoice" data-back-url="{{ $backUrl }}"></title-bar>

    @php
        $rows = old('items', [['quantity' => 1]]);
        $kinds = ['percent' => '%', 'fixed' => 'fixed'];
    @endphp

    {{-- The admin's Vue app compiles this content and strips <script>/<style>: v-pre keeps the form as plain
         DOM, and the stylesheet and script are loaded by URL (see routes/web.php). --}}
    <div v-pre class="inv">
        <link rel="stylesheet" href="{{ $styleUrl }}">

        <div class="inv-head">
            <h3>Create invoice</h3>
            <p>The invoice number is assigned when you save. Seller, numbering and tax rules come from Invoice Settings.</p>
        </div>

        @if ($errors->any())
            <div class="inv-alert err">
                @foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach
            </div>
        @endif

        <form action="{{ $storeUrl }}" method="post" id="invoiceForm" data-preview-url="{{ $previewUrl }}">
            {{ csrf_field() }}
            <div class="inv-body">

                <div class="inv-section">
                    <h4>Bill to</h4>
                    <div class="inv-grid c2">
                        <label class="inv-label">Name *
                            <input class="inv-in" name="buyer[name]" value="{{ old('buyer.name') }}" required></label>
                        <label class="inv-label">Email
                            <input class="inv-in" type="email" name="buyer[email]" value="{{ old('buyer.email') }}"></label>
                        <label class="inv-label">Address <span class="inv-hint">one line per row</span>
                            <textarea class="inv-in" rows="3" name="buyer[address]">{{ old('buyer.address') }}</textarea></label>
                        <div class="inv-grid c2">
                            <label class="inv-label">Phone
                                <input class="inv-in" name="buyer[phone]" value="{{ old('buyer.phone') }}"></label>
                            <label class="inv-label">Tax ID
                                <input class="inv-in" name="buyer[tax_id]" value="{{ old('buyer.tax_id') }}"></label>
                        </div>
                    </div>
                </div>

                <div class="inv-section">
                    <h4>Details</h4>
                    <div class="inv-grid c3">
                        <label class="inv-label">Document type
                            <select class="inv-in" name="profile" data-recalc>
                                @foreach ($profiles as $profileName)
                                    <option value="{{ $profileName }}" {{ old('profile', $defaults['profile']) === $profileName ? 'selected' : '' }}>{{ $profileName }}</option>
                                @endforeach
                            </select></label>
                        <label class="inv-label">Currency
                            <select class="inv-in" name="currency" data-recalc>
                                <option value="">Default for document type</option>
                                @foreach ($currencies as $code)
                                    <option value="{{ $code }}" {{ old('currency') === $code ? 'selected' : '' }}>{{ $code }}</option>
                                @endforeach
                            </select></label>
                        <label class="inv-label">Template
                            <select class="inv-in" name="template">
                                <option value="">Default for document type</option>
                                @foreach ($templates as $name)
                                    <option value="{{ $name }}" {{ old('template') === $name ? 'selected' : '' }}>{{ $name }}</option>
                                @endforeach
                            </select></label>
                        <label class="inv-label">Date
                            <input class="inv-in" type="date" name="date" value="{{ old('date', $defaults['date']) }}" required></label>
                        <label class="inv-label">Due after (days)
                            <input class="inv-in" type="number" min="0" name="due_in" value="{{ old('due_in', $defaults['due_in']) }}"></label>
                        <label class="inv-label">Place of supply <span class="inv-hint">decides IGST or CGST + SGST for the GST document type</span>
                            <input class="inv-in" name="place_of_supply" value="{{ old('place_of_supply') }}" placeholder="e.g. 09-UTTARPRADESH"></label>
                        <label class="inv-label span3">Shipping address <span class="inv-hint">one line per row; leave empty if the same as billing</span>
                            <textarea class="inv-in" rows="2" name="shipping_address">{{ old('shipping_address') }}</textarea></label>
                    </div>
                </div>

                <div class="inv-section">
                    <div class="inv-row-head">
                        <h4>Items</h4>
                        <button type="button" id="addItem" class="inv-btn dark">+ Add item</button>
                    </div>
                    <div class="inv-scroll">
                        <table class="inv-items" id="items">
                            <colgroup>
                                <col style="width:28%"><col style="width:11%"><col style="width:7%"><col style="width:8%">
                                <col style="width:14%"><col style="width:17%"><col style="width:10%"><col style="width:5%">
                            </colgroup>
                            <thead>
                                <tr>
                                    <th>Title / description / HSN / GST %</th><th>Price</th><th>Qty</th><th>Unit</th>
                                    <th>Discount</th><th>Tax (leave empty for automatic GST)</th><th class="num">Line total</th><th></th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($rows as $i => $row)
                                    <tr class="item-row">
                                        <td class="inv-stack">
                                            <input class="inv-in" name="items[{{ $i }}][title]" value="{{ $row['title'] ?? '' }}" placeholder="Title">
                                            <input class="inv-in" name="items[{{ $i }}][description]" value="{{ $row['description'] ?? '' }}" placeholder="Description (optional)">
                                            <div class="inv-pair">
                                                <input class="inv-in" name="items[{{ $i }}][hsn]" value="{{ $row['hsn'] ?? '' }}" placeholder="HSN / SAC">
                                                <input class="inv-in" type="number" step="any" min="0" max="100" name="items[{{ $i }}][gst_rate]" value="{{ $row['gst_rate'] ?? '' }}" placeholder="GST %" data-recalc style="flex:0 0 78px">
                                            </div>
                                        </td>
                                        <td><input class="inv-in" type="number" step="any" name="items[{{ $i }}][unit_price]" value="{{ $row['unit_price'] ?? '' }}" data-recalc></td>
                                        <td><input class="inv-in" type="number" step="any" min="0" name="items[{{ $i }}][quantity]" value="{{ $row['quantity'] ?? 1 }}" data-recalc></td>
                                        <td><input class="inv-in" name="items[{{ $i }}][unit]" value="{{ $row['unit'] ?? '' }}"></td>
                                        <td>
                                            <div class="inv-pair">
                                                <input class="inv-in" type="number" step="any" min="0" name="items[{{ $i }}][discount_value]" value="{{ $row['discount_value'] ?? '' }}" data-recalc>
                                                <select class="inv-in" name="items[{{ $i }}][discount_type]" data-recalc>
                                                    @foreach ($kinds as $k => $kl)<option value="{{ $k }}" {{ ($row['discount_type'] ?? 'percent') === $k ? 'selected' : '' }}>{{ $kl }}</option>@endforeach
                                                </select>
                                            </div>
                                        </td>
                                        <td class="inv-stack">
                                            <input class="inv-in" name="items[{{ $i }}][tax_label]" value="{{ $row['tax_label'] ?? '' }}" placeholder="e.g. VAT, IGST" data-recalc>
                                            <div class="inv-pair">
                                                <input class="inv-in" type="number" step="any" min="0" name="items[{{ $i }}][tax_rate]" value="{{ $row['tax_rate'] ?? '' }}" placeholder="rate" data-recalc>
                                                <select class="inv-in" name="items[{{ $i }}][tax_type]" data-recalc>
                                                    @foreach ($kinds as $k => $kl)<option value="{{ $k }}" {{ ($row['tax_type'] ?? 'percent') === $k ? 'selected' : '' }}>{{ $kl }}</option>@endforeach
                                                </select>
                                            </div>
                                        </td>
                                        <td class="line-total">-</td>
                                        <td class="remove-cell"><button type="button" class="inv-btn link remove-item" title="Remove">&times;</button></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="inv-split inv-section">
                    <div class="inv-grid">
                        <div class="inv-pair">
                            <label class="inv-label" style="flex:1 1 auto">Invoice discount
                                <input class="inv-in" type="number" step="any" min="0" name="discount_value" value="{{ old('discount_value') }}" data-recalc></label>
                            <label class="inv-label" style="flex:0 0 84px">&nbsp;
                                <select class="inv-in" name="discount_type" data-recalc>
                                    @foreach ($kinds as $k => $kl)<option value="{{ $k }}" {{ old('discount_type', 'percent') === $k ? 'selected' : '' }}>{{ $kl }}</option>@endforeach
                                </select></label>
                        </div>
                        <label class="inv-label">Discount name <span class="inv-hint">optional</span>
                            <input class="inv-in" name="discount_label" value="{{ old('discount_label') }}"></label>
                        <label class="inv-label">Shipping
                            <input class="inv-in" type="number" step="any" min="0" name="shipping" value="{{ old('shipping') }}" data-recalc></label>
                    </div>
                    <div class="inv-totals" id="totals">
                        <div class="line"><span>Subtotal</span><b data-t="gross">-</b></div>
                        <div class="line"><span>Discount</span><b data-t="discount">-</b></div>
                        <div id="taxRows"></div>
                        <div class="line"><span>Shipping</span><b data-t="shipping">-</b></div>
                        <div class="line grand"><span>Total</span><b data-t="total">-</b></div>
                        <div class="err" id="previewError"></div>
                    </div>
                </div>

                <div class="inv-grid c2">
                    <label class="inv-label">Notes
                        <textarea class="inv-in" rows="3" name="notes">{{ old('notes', $defaults['notes']) }}</textarea></label>
                    <label class="inv-label">Terms
                        <textarea class="inv-in" rows="3" name="terms">{{ old('terms', $defaults['terms']) }}</textarea></label>
                </div>
            </div>
            <div class="inv-foot">
                <button type="submit" class="inv-btn">Create invoice</button>
            </div>
        </form>
        <script src="{{ $scriptUrl }}"></script>
    </div>
@endsection
