// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'summary19.dart';
import 'tips18.dart';

part 'data537.g.dart';

@JsonSerializable()
class Data537 {
  const Data537({
    required this.shiftUuid,
    required this.businessDate,
    required this.ownOnly,
    required this.summary,
    required this.tips,
  });

  factory Data537.fromJson(Map<String, Object?> json) =>
      _$Data537FromJson(json);

  @JsonKey(name: 'shift_uuid')
  final String? shiftUuid;
  @JsonKey(name: 'business_date')
  final String businessDate;
  @JsonKey(name: 'own_only')
  final bool ownOnly;
  final Summary19 summary;
  final List<Tips18> tips;

  Map<String, Object?> toJson() => _$Data537ToJson(this);
}
