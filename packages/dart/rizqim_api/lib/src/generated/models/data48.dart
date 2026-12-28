// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data48.g.dart';

@JsonSerializable()
class Data48 {
  const Data48({
    required this.address,
    required this.lat,
    required this.lng,
    required this.district,
    required this.region,
  });

  factory Data48.fromJson(Map<String, Object?> json) => _$Data48FromJson(json);

  final String address;
  final num lat;
  final num lng;
  final String? district;
  final String? region;

  Map<String, Object?> toJson() => _$Data48ToJson(this);
}
