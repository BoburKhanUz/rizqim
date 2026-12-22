// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'modifiers4.g.dart';

@JsonSerializable()
class Modifiers4 {
  const Modifiers4({
    required this.modifierId,
    required this.name,
    required this.groupId,
    required this.groupName,
    required this.priceDelta,
    required this.status,
    required this.unitCost,
    required this.margin,
    required this.missing,
    required this.versionNo,
  });

  factory Modifiers4.fromJson(Map<String, Object?> json) =>
      _$Modifiers4FromJson(json);

  @JsonKey(name: 'modifier_id')
  final int modifierId;
  final String name;
  @JsonKey(name: 'group_id')
  final int groupId;
  @JsonKey(name: 'group_name')
  final String groupName;
  @JsonKey(name: 'price_delta')
  final String priceDelta;
  final String status;
  @JsonKey(name: 'unit_cost')
  final String? unitCost;
  final String? margin;
  final List<int> missing;
  @JsonKey(name: 'version_no')
  final int? versionNo;

  Map<String, Object?> toJson() => _$Modifiers4ToJson(this);
}
