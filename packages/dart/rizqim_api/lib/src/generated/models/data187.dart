// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'limits.dart';
import 'stations.dart';
import 'products5.dart';

part 'data187.g.dart';

@JsonSerializable()
class Data187 {
  const Data187({
    required this.branchId,
    required this.enabled,
    required this.expoScope,
    required this.limits,
    required this.stations,
    required this.products,
  });

  factory Data187.fromJson(Map<String, Object?> json) =>
      _$Data187FromJson(json);

  @JsonKey(name: 'branch_id')
  final int branchId;
  final bool enabled;
  @JsonKey(name: 'expo_scope')
  final String expoScope;
  final Limits limits;
  final List<Stations> stations;
  final List<Products5> products;

  Map<String, Object?> toJson() => _$Data187ToJson(this);
}
