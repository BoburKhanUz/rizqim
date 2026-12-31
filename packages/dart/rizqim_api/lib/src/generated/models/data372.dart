// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'packages2.dart';
import 'extras3.dart';
import 'halls6.dart';
import 'settings8.dart';
import 'event_types2.dart';

part 'data372.g.dart';

@JsonSerializable()
class Data372 {
  const Data372({
    required this.packages,
    required this.extras,
    required this.halls,
    required this.settings,
    required this.eventTypes,
  });

  factory Data372.fromJson(Map<String, Object?> json) =>
      _$Data372FromJson(json);

  final List<Packages2> packages;
  final List<Extras3> extras;
  final List<Halls6> halls;
  final Settings8 settings;
  @JsonKey(name: 'event_types')
  final List<EventTypes2> eventTypes;

  Map<String, Object?> toJson() => _$Data372ToJson(this);
}
