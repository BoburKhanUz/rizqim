// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'delivery12.g.dart';

@JsonSerializable()
class Delivery12 {
  const Delivery12({
    required this.address,
    required this.latitude,
    required this.longitude,
    required this.zoneName,
    this.distanceKm,
  });

  factory Delivery12.fromJson(Map<String, Object?> json) =>
      _$Delivery12FromJson(json);

  final String? address;
  final num? latitude;
  final num? longitude;
  @JsonKey(name: 'zone_name')
  final String? zoneName;
  @JsonKey(name: 'distance_km')
  final num? distanceKm;

  Map<String, Object?> toJson() => _$Delivery12ToJson(this);
}
