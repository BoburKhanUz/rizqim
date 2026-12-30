// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'dropoff5.g.dart';

@JsonSerializable()
class Dropoff5 {
  const Dropoff5({
    required this.address,
    required this.entrance,
    required this.floor,
    required this.apartment,
    required this.note,
    required this.lat,
    required this.lng,
  });

  factory Dropoff5.fromJson(Map<String, Object?> json) =>
      _$Dropoff5FromJson(json);

  final String? address;
  final String? entrance;
  final String? floor;
  final String? apartment;
  final String? note;
  final num? lat;
  final num? lng;

  Map<String, Object?> toJson() => _$Dropoff5ToJson(this);
}
