// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'stations2.dart';

part 'kitchen_output2.g.dart';

@JsonSerializable()
class KitchenOutput2 {
  const KitchenOutput2({required this.stations});

  factory KitchenOutput2.fromJson(Map<String, Object?> json) =>
      _$KitchenOutput2FromJson(json);

  final List<Stations2> stations;

  Map<String, Object?> toJson() => _$KitchenOutput2ToJson(this);
}
