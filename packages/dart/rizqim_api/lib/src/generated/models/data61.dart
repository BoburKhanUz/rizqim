// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data61.g.dart';

@JsonSerializable()
class Data61 {
  const Data61({
    required this.address,
    required this.lat,
    required this.lng,
    required this.district,
    required this.region,
  });

  factory Data61.fromJson(Map<String, Object?> json) => _$Data61FromJson(json);

  final String address;
  final num lat;
  final num lng;
  final String? district;
  final String? region;

  Map<String, Object?> toJson() => _$Data61ToJson(this);
}
