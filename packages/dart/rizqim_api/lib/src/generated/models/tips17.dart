// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'by_method13.dart';
import 'by_staff7.dart';
import 'corrections18.dart';

part 'tips17.g.dart';

@JsonSerializable()
class Tips17 {
  const Tips17({
    required this.count,
    required this.amount,
    required this.byMethod,
    required this.personal,
    required this.pool,
    required this.unassigned,
    required this.byStaff,
    required this.corrections,
  });

  factory Tips17.fromJson(Map<String, Object?> json) => _$Tips17FromJson(json);

  final int count;
  final String amount;
  @JsonKey(name: 'by_method')
  final List<ByMethod13> byMethod;
  final String personal;
  final String pool;
  final String unassigned;
  @JsonKey(name: 'by_staff')
  final List<ByStaff7> byStaff;
  final Corrections18 corrections;

  Map<String, Object?> toJson() => _$Tips17ToJson(this);
}
