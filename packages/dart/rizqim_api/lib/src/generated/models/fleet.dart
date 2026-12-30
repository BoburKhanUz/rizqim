// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'fleet.g.dart';

@JsonSerializable()
class Fleet {
  const Fleet({
    required this.state,
    required this.text,
    required this.name,
    required this.phone,
  });

  factory Fleet.fromJson(Map<String, Object?> json) => _$FleetFromJson(json);

  final String state;
  final String text;
  final String? name;
  final String? phone;

  Map<String, Object?> toJson() => _$FleetToJson(this);
}
