// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'event13.dart';

part 'data409.g.dart';

@JsonSerializable()
class Data409 {
  const Data409({required this.event});

  factory Data409.fromJson(Map<String, Object?> json) =>
      _$Data409FromJson(json);

  final Event13 event;

  Map<String, Object?> toJson() => _$Data409ToJson(this);
}
