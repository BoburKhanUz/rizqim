// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'modifiers52.g.dart';

@JsonSerializable()
class Modifiers52 {
  const Modifiers52({
    required this.id,
    required this.uuid,
    required this.groupId,
    required this.groupName,
    required this.name,
    required this.priceDelta,
    required this.quantity,
    required this.total,
  });

  factory Modifiers52.fromJson(Map<String, Object?> json) =>
      _$Modifiers52FromJson(json);

  final int id;
  final String uuid;
  @JsonKey(name: 'group_id')
  final int? groupId;
  @JsonKey(name: 'group_name')
  final String? groupName;
  final String name;
  @JsonKey(name: 'price_delta')
  final String priceDelta;
  final int quantity;
  final String total;

  Map<String, Object?> toJson() => _$Modifiers52ToJson(this);
}
