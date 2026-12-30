// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'event2.dart';
import 'settlement2.dart';

part 'data371.g.dart';

@JsonSerializable()
class Data371 {
  const Data371({required this.event, required this.settlement});

  factory Data371.fromJson(Map<String, Object?> json) =>
      _$Data371FromJson(json);

  final Event2 event;
  final Settlement2 settlement;

  Map<String, Object?> toJson() => _$Data371ToJson(this);
}
