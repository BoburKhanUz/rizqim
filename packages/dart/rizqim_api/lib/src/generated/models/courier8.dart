// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'fleet_courier_state.dart';

part 'courier8.g.dart';

@JsonSerializable()
class Courier8 {
  const Courier8({
    required this.id,
    required this.name,
    required this.phone,
    required this.store,
    required this.branch,
    required this.permissions,
    required this.kind,
    required this.state,
  });

  factory Courier8.fromJson(Map<String, Object?> json) =>
      _$Courier8FromJson(json);

  final int id;
  final String name;
  final String? phone;
  final dynamic store;
  final dynamic branch;
  final List<String> permissions;
  final String kind;
  final FleetCourierState state;

  Map<String, Object?> toJson() => _$Courier8ToJson(this);
}
