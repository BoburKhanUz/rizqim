// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'modifiers5.g.dart';

@JsonSerializable()
class Modifiers5 {
  const Modifiers5({
    required this.modifierId,
    required this.name,
    required this.groupId,
    required this.groupName,
    required this.priceDelta,
    required this.versionNo,
    required this.statusNow,
    required this.statusIf,
    required this.unitCostNow,
    required this.unitCostIf,
    required this.delta,
    required this.affected,
  });

  factory Modifiers5.fromJson(Map<String, Object?> json) =>
      _$Modifiers5FromJson(json);

  @JsonKey(name: 'modifier_id')
  final int modifierId;
  final String name;
  @JsonKey(name: 'group_id')
  final int groupId;
  @JsonKey(name: 'group_name')
  final String groupName;
  @JsonKey(name: 'price_delta')
  final String priceDelta;
  @JsonKey(name: 'version_no')
  final int? versionNo;
  @JsonKey(name: 'status_now')
  final String statusNow;
  @JsonKey(name: 'status_if')
  final String statusIf;
  @JsonKey(name: 'unit_cost_now')
  final String? unitCostNow;
  @JsonKey(name: 'unit_cost_if')
  final String? unitCostIf;
  final String? delta;
  final bool affected;

  Map<String, Object?> toJson() => _$Modifiers5ToJson(this);
}
