// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'receipt.dart';
import 'tax_regime.dart';
import 'vat_total.dart';
import 'old_lines.dart';
import 'new_lines.dart';

part 'data211.g.dart';

@JsonSerializable()
class Data211 {
  const Data211({
    required this.receipt,
    required this.canRebuild,
    required this.blockedReason,
    required this.blockedMessage,
    required this.taxRegime,
    required this.total,
    required this.vatTotal,
    required this.currentRegimeVatTotal,
    required this.oldLines,
    required this.newLines,
  });

  factory Data211.fromJson(Map<String, Object?> json) =>
      _$Data211FromJson(json);

  final Receipt receipt;
  @JsonKey(name: 'can_rebuild')
  final bool canRebuild;
  @JsonKey(name: 'blocked_reason')
  final String? blockedReason;
  @JsonKey(name: 'blocked_message')
  final String? blockedMessage;
  @JsonKey(name: 'tax_regime')
  final TaxRegime taxRegime;
  final String total;
  @JsonKey(name: 'vat_total')
  final VatTotal vatTotal;
  @JsonKey(name: 'current_regime_vat_total')
  final String? currentRegimeVatTotal;
  @JsonKey(name: 'old_lines')
  final List<OldLines> oldLines;
  @JsonKey(name: 'new_lines')
  final List<NewLines>? newLines;

  Map<String, Object?> toJson() => _$Data211ToJson(this);
}
