// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'business_day.dart';
import 'days3.dart';

part 'data97.g.dart';

@JsonSerializable()
class Data97 {
  const Data97({
    required this.branchId,
    required this.businessDay,
    required this.days,
  });

  factory Data97.fromJson(Map<String, Object?> json) => _$Data97FromJson(json);

  @JsonKey(name: 'branch_id')
  final int branchId;
  @JsonKey(name: 'business_day')
  final BusinessDay businessDay;
  final List<Days3> days;

  Map<String, Object?> toJson() => _$Data97ToJson(this);
}
