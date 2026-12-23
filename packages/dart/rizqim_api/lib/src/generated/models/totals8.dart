// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'totals8.g.dart';

@JsonSerializable()
class Totals8 {
  const Totals8({
    required this.shortageAmount,
    required this.surplusAmount,
    required this.shortageAmountPartial,
    required this.surplusAmountPartial,
  });

  factory Totals8.fromJson(Map<String, Object?> json) =>
      _$Totals8FromJson(json);

  @JsonKey(name: 'shortage_amount')
  final String shortageAmount;
  @JsonKey(name: 'surplus_amount')
  final String surplusAmount;
  @JsonKey(name: 'shortage_amount_partial')
  final bool shortageAmountPartial;
  @JsonKey(name: 'surplus_amount_partial')
  final bool surplusAmountPartial;

  Map<String, Object?> toJson() => _$Totals8ToJson(this);
}
