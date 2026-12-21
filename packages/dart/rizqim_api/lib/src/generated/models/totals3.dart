// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'by_method2.dart';
import 'by_staff.dart';
import 'corrections.dart';

part 'totals3.g.dart';

@JsonSerializable()
class Totals3 {
  const Totals3({
    required this.count,
    required this.amount,
    required this.byMethod,
    required this.personal,
    required this.pool,
    required this.unassigned,
    required this.byStaff,
    required this.corrections,
  });

  factory Totals3.fromJson(Map<String, Object?> json) =>
      _$Totals3FromJson(json);

  final int count;
  final String amount;
  @JsonKey(name: 'by_method')
  final List<ByMethod2> byMethod;
  final String personal;
  final String pool;
  final String unassigned;
  @JsonKey(name: 'by_staff')
  final List<ByStaff> byStaff;
  final Corrections corrections;

  Map<String, Object?> toJson() => _$Totals3ToJson(this);
}
