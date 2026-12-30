// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'limits3.dart';
import 'stations5.dart';
import 'products7.dart';

part 'data200.g.dart';

@JsonSerializable()
class Data200 {
  const Data200({
    required this.branchId,
    required this.enabled,
    required this.expoScope,
    required this.limits,
    required this.stations,
    required this.products,
  });

  factory Data200.fromJson(Map<String, Object?> json) =>
      _$Data200FromJson(json);

  @JsonKey(name: 'branch_id')
  final int branchId;
  final bool enabled;
  @JsonKey(name: 'expo_scope')
  final String expoScope;
  final Limits3 limits;
  final List<Stations5> stations;
  final List<Products7> products;

  Map<String, Object?> toJson() => _$Data200ToJson(this);
}
