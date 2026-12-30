// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data135.dart';

part 'get_v1_owner_costing_menu_response.g.dart';

@JsonSerializable()
class GetV1OwnerCostingMenuResponse {
  const GetV1OwnerCostingMenuResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory GetV1OwnerCostingMenuResponse.fromJson(Map<String, Object?> json) =>
      _$GetV1OwnerCostingMenuResponseFromJson(json);

  final bool success;
  final String message;
  final Data135 data;

  Map<String, Object?> toJson() => _$GetV1OwnerCostingMenuResponseToJson(this);
}
