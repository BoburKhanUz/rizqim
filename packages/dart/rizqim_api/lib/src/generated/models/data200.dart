// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'kinds.dart';
import 'stations6.dart';

part 'data200.g.dart';

@JsonSerializable()
class Data200 {
  const Data200({required this.kinds, required this.stations});

  factory Data200.fromJson(Map<String, Object?> json) =>
      _$Data200FromJson(json);

  final List<Kinds> kinds;
  final List<Stations6> stations;

  Map<String, Object?> toJson() => _$Data200ToJson(this);
}
