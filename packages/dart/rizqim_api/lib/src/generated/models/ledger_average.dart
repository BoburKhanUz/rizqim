// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'ledger_average.g.dart';

@JsonSerializable()
class LedgerAverage {
  const LedgerAverage({required this.cost, required this.share});

  factory LedgerAverage.fromJson(Map<String, Object?> json) =>
      _$LedgerAverageFromJson(json);

  final String cost;
  final String? share;

  Map<String, Object?> toJson() => _$LedgerAverageToJson(this);
}
