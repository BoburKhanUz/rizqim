// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'limits2.dart';
import 'stations4.dart';
import 'products6.dart';

part 'data210.g.dart';

@JsonSerializable()
class Data210 {
  const Data210({
    required this.branchId,
    required this.enabled,
    required this.expoScope,
    required this.limits,
    required this.stations,
    required this.products,
  });

  factory Data210.fromJson(Map<String, Object?> json) =>
      _$Data210FromJson(json);

  @JsonKey(name: 'branch_id')
  final int branchId;
  final bool enabled;
  @JsonKey(name: 'expo_scope')
  final String expoScope;
  final Limits2 limits;
  final List<Stations4> stations;
  final List<Products6> products;

  Map<String, Object?> toJson() => _$Data210ToJson(this);
}
