// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'by_method3.dart';
import 'late_value.dart';

part 'refunds2.g.dart';

@JsonSerializable()
class Refunds2 {
  const Refunds2({
    required this.count,
    required this.amount,
    required this.byMethod,
    required this.lateValue,
  });

  factory Refunds2.fromJson(Map<String, Object?> json) =>
      _$Refunds2FromJson(json);

  final int count;
  final String amount;
  @JsonKey(name: 'by_method')
  final List<ByMethod3> byMethod;

  /// The name has been replaced because it contains a keyword. Original name: `late`.
  @JsonKey(name: 'late')
  final LateValue lateValue;

  Map<String, Object?> toJson() => _$Refunds2ToJson(this);
}
