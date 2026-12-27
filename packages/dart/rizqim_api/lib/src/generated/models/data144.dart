// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'kinds.dart';
import 'stations4.dart';

part 'data144.g.dart';

@JsonSerializable()
class Data144 {
  const Data144({required this.kinds, required this.stations});

  factory Data144.fromJson(Map<String, Object?> json) =>
      _$Data144FromJson(json);

  final List<Kinds> kinds;
  final List<Stations4> stations;

  Map<String, Object?> toJson() => _$Data144ToJson(this);
}
