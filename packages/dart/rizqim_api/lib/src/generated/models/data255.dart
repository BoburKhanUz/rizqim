// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'period6.dart';
import 'summary6.dart';
import 'anonymous.dart';
import 'months.dart';
import 'histogram.dart';
import 'top.dart';

part 'data255.g.dart';

@JsonSerializable()
class Data255 {
  const Data255({
    required this.period,
    required this.branchId,
    required this.collecting,
    required this.computedAt,
    required this.summary,
    required this.anonymous,
    required this.months,
    required this.histogram,
    required this.top,
  });

  factory Data255.fromJson(Map<String, Object?> json) =>
      _$Data255FromJson(json);

  final Period6 period;
  @JsonKey(name: 'branch_id')
  final int? branchId;
  final bool collecting;
  @JsonKey(name: 'computed_at')
  final String? computedAt;
  final Summary6 summary;
  final Anonymous anonymous;
  final List<Months> months;
  final List<Histogram> histogram;
  final List<Top>? top;

  Map<String, Object?> toJson() => _$Data255ToJson(this);
}
