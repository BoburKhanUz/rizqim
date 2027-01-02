// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'store_format.dart';
import 'point.dart';
import 'menu3.dart';
import 'work3.dart';

part 'v1_agents_places_uuid_request_body.g.dart';

@JsonSerializable()
class V1AgentsPlacesUuidRequestBody {
  const V1AgentsPlacesUuidRequestBody({
    this.version,
    this.name,
    this.kind,
    this.point,
    this.address,
    this.districtId,
    this.ownerName,
    this.ownerPhone,
    this.tin,
    this.menu,
    this.work,
  });

  factory V1AgentsPlacesUuidRequestBody.fromJson(Map<String, Object?> json) =>
      _$V1AgentsPlacesUuidRequestBodyFromJson(json);

  final int? version;
  final String? name;
  final StoreFormat? kind;
  final Point? point;
  final String? address;
  @JsonKey(name: 'district_id')
  final int? districtId;
  @JsonKey(name: 'owner_name')
  final String? ownerName;
  @JsonKey(name: 'owner_phone')
  final String? ownerPhone;
  final String? tin;
  final List<Menu3>? menu;
  final Work3? work;

  Map<String, Object?> toJson() => _$V1AgentsPlacesUuidRequestBodyToJson(this);
}
