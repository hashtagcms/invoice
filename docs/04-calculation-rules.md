# Calculation rules

All maths lives in `HashtagCms\Invoice\Calculation\TotalsCalculator`. Amounts are integer minor units (cents; yen for 0-decimal currencies).

## Order of operations

1. **Line gross** = unit price x quantity.
2. **Line discount** (percent of the line, or a fixed amount for the whole line). It can never exceed the line value, and it is ignored on credit lines (negative gross).
3. **Invoice discounts** are applied one after another to the sum of the discounted lines. A discount can never take more than what is left.
4. Each invoice discount is **shared out** to the lines in proportion to their value. With `rounding.scope = line` the shares are whole cents that add up exactly (the remainder goes to the last lines).
5. **Tax** is worked out per line on the base:
   - `tax_order = after_discount` (default): base = line after all discounts.
   - `before_discount` (exclusive prices only): base = line gross.
6. **Shipping** is added to the total untaxed.

## Tax modes

| `tax_mode` | Meaning | Line `net` | Line `total` |
|---|---|---|---|
| `exclusive` | Prices exclude tax; tax is added | payable | net + tax |
| `inclusive` | Prices include tax; tax is extracted | payable - tax | payable |

`inclusive` with `before_discount` is rejected: the result would not be consistent.

Percent taxes use the base. A **compound** tax (`Tax::percent('PST', 5, true)`, or `compound_taxes => true` for taxes that do not say) uses base plus the taxes listed before it. Fixed taxes (`Tax::fixed('Eco fee', 1.5)`) are a flat amount per line. In inclusive mode the pre-tax amount is solved exactly, including compound and fixed taxes.

Taxes with the same label, type and rate are summed in the invoice's tax breakdown.

## Rounding

`rounding.mode`: `half_up`, `half_down`, `half_even`, `up`, `down` (the last two round away from / towards zero).

`rounding.scope`:

- `line`: every amount is rounded as it is computed; the lines add up to the summary exactly.
- `total`: full precision is kept and each summary figure is rounded once. Lines are displayed rounded, so they may differ from the summary by a cent.

Either way: `total = net + tax + shipping` and `tax breakdown sums to the tax total`.

## Worked example

3 x 19.99 with 10% line discount and 21% VAT, exclusive, `half_up`:

| | cents |
|---|---|
| gross | 5997 |
| discount (599.7) | 600 |
| net | 5397 |
| VAT 21% (1133.37) | 1133 |
| total | 6530 |

## Guarantees (tested)

A randomised test generates 400 invoices with random items, discounts, taxes (percent, fixed, compound), modes, orders and rounding settings and asserts the identities above on every one.
