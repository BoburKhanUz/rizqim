// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'v1_area_demand_request_body.g.dart';

@JsonSerializable()
class V1AreaDemandRequestBody {
  const V1AreaDemandRequestBody({
    required this.lat,
    required this.lng,
    this.region,
    this.district,
  });

  factory V1AreaDemandRequestBody.fromJson(Map<String, Object?> json) =>
      _$V1AreaDemandRequestBodyFromJson(json);

  final num lat;
  final num lng;
  final String? region;
  final String? district;

  Map<String, Object?> toJson() => _$V1AreaDemandRequestBodyToJson(this);
}
