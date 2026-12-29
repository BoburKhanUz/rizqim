// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

/// Phase 7, K2 (docs/PHASE7_PLAN.md 5.3, docs/PHASE7_K2_PLAN.md 2.1): what an entry of a courier's account is (`courier_cash_entries.type`). The sign is the account's: above zero the courier owes the store more.
/// | |.
/// |---|.
/// | `collected` <br/> + the cash of a delivered order |.
/// | `handover` <br/> − cash the store received from the courier (a courier_cash_handovers row) |.
/// | `payout` <br/> + cash the store gave the courier back (a courier_cash_handovers row) |.
/// | `fee_kept` <br/> − the delivery fee, where the fee is the courier's pay |.
/// | `goods_lost` <br/> + food that did not come back |.
/// | `shortage` <br/> − a debt the store gives up (audited) |.
/// | `non_cash` <br/> − an order booked as cash whose customer paid by transfer |.
/// | `adjustment` <br/> ± a correction by hand; above zero a charge (POST /dispatch/cash/{courier_id}/charge). Or a line taken back: `reverses_id` names it, once each |.
@JsonEnum()
enum CashEntryType {
  @JsonValue('collected')
  collected('collected'),
  @JsonValue('handover')
  handover('handover'),
  @JsonValue('payout')
  payout('payout'),
  @JsonValue('fee_kept')
  feeKept('fee_kept'),
  @JsonValue('goods_lost')
  goodsLost('goods_lost'),
  @JsonValue('shortage')
  shortage('shortage'),
  @JsonValue('non_cash')
  nonCash('non_cash'),
  @JsonValue('adjustment')
  adjustment('adjustment'),

  /// Default value for all unparsed values, allows backward compatibility when adding new values on the backend.
  $unknown(null);

  const CashEntryType(this.json);

  factory CashEntryType.fromJson(String json) =>
      values.firstWhere((e) => e.json == json, orElse: () => $unknown);

  final String? json;
  String toJson() {
    final value = json;
    if (value == null) {
      throw StateError(
        'Cannot convert enum value with null JSON representation to String. '
        'This usually happens for \$unknown or @JsonValue(null) entries.',
      );
    }
    return value as String;
  }

  @override
  String toString() => json?.toString() ?? super.toString();

  /// Returns all defined enum values excluding the $unknown value.
  static List<CashEntryType> get $valuesDefined =>
      values.where((value) => value != $unknown).toList();
}
