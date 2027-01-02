// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data71.g.dart';

@JsonSerializable()
class Data71 {
  const Data71({
    required this.address,
    required this.lat,
    required this.lng,
    required this.district,
    required this.region,
  });

  factory Data71.fromJson(Map<String, Object?> json) => _$Data71FromJson(json);

  final String address;
  final num lat;
  final num lng;
  final String? district;
  final String? region;

  Map<String, Object?> toJson() => _$Data71ToJson(this);
}
