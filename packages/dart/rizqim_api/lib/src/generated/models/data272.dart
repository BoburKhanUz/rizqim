// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'event13.dart';

part 'data272.g.dart';

@JsonSerializable()
class Data272 {
  const Data272({required this.event});

  factory Data272.fromJson(Map<String, Object?> json) =>
      _$Data272FromJson(json);

  final Event13 event;

  Map<String, Object?> toJson() => _$Data272ToJson(this);
}
