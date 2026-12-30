// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'kinds.dart';
import 'stations6.dart';

part 'data204.g.dart';

@JsonSerializable()
class Data204 {
  const Data204({required this.kinds, required this.stations});

  factory Data204.fromJson(Map<String, Object?> json) =>
      _$Data204FromJson(json);

  final List<Kinds> kinds;
  final List<Stations6> stations;

  Map<String, Object?> toJson() => _$Data204ToJson(this);
}
