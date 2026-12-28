// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'event13.dart';

part 'data351.g.dart';

@JsonSerializable()
class Data351 {
  const Data351({required this.event});

  factory Data351.fromJson(Map<String, Object?> json) =>
      _$Data351FromJson(json);

  final Event13 event;

  Map<String, Object?> toJson() => _$Data351ToJson(this);
}
