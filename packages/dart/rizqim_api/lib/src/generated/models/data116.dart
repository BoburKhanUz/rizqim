// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'pos_settings.dart';
import 'kitchen_output.dart';

part 'data116.g.dart';

@JsonSerializable()
class Data116 {
  const Data116({
    required this.branchId,
    required this.timezone,
    required this.businessDayStartsAt,
    required this.posSettings,
    required this.kitchenOutput,
  });

  factory Data116.fromJson(Map<String, Object?> json) =>
      _$Data116FromJson(json);

  @JsonKey(name: 'branch_id')
  final int branchId;
  final String timezone;
  @JsonKey(name: 'business_day_starts_at')
  final String businessDayStartsAt;
  @JsonKey(name: 'pos_settings')
  final PosSettings posSettings;
  @JsonKey(name: 'kitchen_output')
  final KitchenOutput kitchenOutput;

  Map<String, Object?> toJson() => _$Data116ToJson(this);
}
