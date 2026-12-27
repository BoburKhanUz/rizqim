// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'event2.dart';
import 'settlement2.dart';

part 'data306.g.dart';

@JsonSerializable()
class Data306 {
  const Data306({required this.event, required this.settlement});

  factory Data306.fromJson(Map<String, Object?> json) =>
      _$Data306FromJson(json);

  final Event2 event;
  final Settlement2 settlement;

  Map<String, Object?> toJson() => _$Data306ToJson(this);
}
