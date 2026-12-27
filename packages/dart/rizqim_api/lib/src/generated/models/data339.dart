// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'event2.dart';
import 'settlement2.dart';

part 'data339.g.dart';

@JsonSerializable()
class Data339 {
  const Data339({required this.event, required this.settlement});

  factory Data339.fromJson(Map<String, Object?> json) =>
      _$Data339FromJson(json);

  final Event2 event;
  final Settlement2 settlement;

  Map<String, Object?> toJson() => _$Data339ToJson(this);
}
