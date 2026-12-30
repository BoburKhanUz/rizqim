// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'pickup8.g.dart';

@JsonSerializable()
class Pickup8 {
  const Pickup8({required this.lat, required this.lng});

  factory Pickup8.fromJson(Map<String, Object?> json) =>
      _$Pickup8FromJson(json);

  final num lat;
  final num lng;

  Map<String, Object?> toJson() => _$Pickup8ToJson(this);
}
