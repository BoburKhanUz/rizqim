// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'rows9.g.dart';

@JsonSerializable()
class Rows9 {
  const Rows9({
    required this.ingredientId,
    required this.name,
    required this.baseUnit,
    required this.firstCount,
    required this.negativeBefore,
    required this.noReceipts,
    required this.latePostings,
    required this.expected,
    required this.counted,
    required this.difference,
    required this.opening,
    required this.receipts,
    required this.theoretical,
    required this.waste,
    required this.closing,
    required this.actualUsage,
    required this.variance,
    required this.variancePercent,
    this.varianceAmount,
  });

  factory Rows9.fromJson(Map<String, Object?> json) => _$Rows9FromJson(json);

  @JsonKey(name: 'ingredient_id')
  final int ingredientId;
  final String? name;
  @JsonKey(name: 'base_unit')
  final String? baseUnit;
  @JsonKey(name: 'first_count')
  final bool firstCount;
  @JsonKey(name: 'negative_before')
  final bool negativeBefore;
  @JsonKey(name: 'no_receipts')
  final bool noReceipts;
  @JsonKey(name: 'late_postings')
  final int latePostings;
  final String expected;
  final String counted;
  final String difference;
  final String? opening;
  final String? receipts;
  final String? theoretical;
  final String? waste;
  final String? closing;
  @JsonKey(name: 'actual_usage')
  final String? actualUsage;
  final String? variance;
  @JsonKey(name: 'variance_percent')
  final String? variancePercent;
  @JsonKey(name: 'variance_amount')
  final String? varianceAmount;

  Map<String, Object?> toJson() => _$Rows9ToJson(this);
}
