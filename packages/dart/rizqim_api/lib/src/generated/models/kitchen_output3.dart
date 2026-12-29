// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'stations13.dart';

part 'kitchen_output3.g.dart';

@JsonSerializable()
class KitchenOutput3 {
  const KitchenOutput3({required this.stations});

  factory KitchenOutput3.fromJson(Map<String, Object?> json) =>
      _$KitchenOutput3FromJson(json);

  final List<Stations13> stations;

  Map<String, Object?> toJson() => _$KitchenOutput3ToJson(this);
}
