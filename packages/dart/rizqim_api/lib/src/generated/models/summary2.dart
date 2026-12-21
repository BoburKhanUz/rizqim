// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'statement_summary_row.dart';

part 'summary2.g.dart';

@JsonSerializable()
class Summary2 {
  const Summary2({
    required this.key,
    required this.label,
    required this.amount,
    required this.netEffect,
  });

  factory Summary2.fromJson(Map<String, Object?> json) =>
      _$Summary2FromJson(json);

  final StatementSummaryRow key;
  final String label;
  final String amount;
  @JsonKey(name: 'net_effect')
  final String netEffect;

  Map<String, Object?> toJson() => _$Summary2ToJson(this);
}
