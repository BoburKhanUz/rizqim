// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'limits.dart';
import 'stations3.dart';
import 'products5.dart';

part 'data208.g.dart';

@JsonSerializable()
class Data208 {
  const Data208({
    required this.branchId,
    required this.enabled,
    required this.expoScope,
    required this.limits,
    required this.stations,
    required this.products,
  });

  factory Data208.fromJson(Map<String, Object?> json) =>
      _$Data208FromJson(json);

  @JsonKey(name: 'branch_id')
  final int branchId;
  final bool enabled;
  @JsonKey(name: 'expo_scope')
  final String expoScope;
  final Limits limits;
  final List<Stations3> stations;
  final List<Products5> products;

  Map<String, Object?> toJson() => _$Data208ToJson(this);
}
