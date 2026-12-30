// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'pos_settings.dart';
import 'kitchen_output.dart';

part 'data127.g.dart';

@JsonSerializable()
class Data127 {
  const Data127({
    required this.branchId,
    required this.timezone,
    required this.businessDayStartsAt,
    required this.posSettings,
    required this.kitchenOutput,
  });

  factory Data127.fromJson(Map<String, Object?> json) =>
      _$Data127FromJson(json);

  @JsonKey(name: 'branch_id')
  final int branchId;
  final String timezone;
  @JsonKey(name: 'business_day_starts_at')
  final String businessDayStartsAt;
  @JsonKey(name: 'pos_settings')
  final PosSettings posSettings;
  @JsonKey(name: 'kitchen_output')
  final KitchenOutput kitchenOutput;

  Map<String, Object?> toJson() => _$Data127ToJson(this);
}
