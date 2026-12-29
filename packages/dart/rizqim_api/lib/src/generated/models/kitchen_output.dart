// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'stations.dart';

part 'kitchen_output.g.dart';

@JsonSerializable()
class KitchenOutput {
  const KitchenOutput({required this.stations});

  factory KitchenOutput.fromJson(Map<String, Object?> json) =>
      _$KitchenOutputFromJson(json);

  final List<Stations> stations;

  Map<String, Object?> toJson() => _$KitchenOutputToJson(this);
}
