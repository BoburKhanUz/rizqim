// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'slots10.dart';

part 'data497.g.dart';

@JsonSerializable()
class Data497 {
  const Data497({required this.slots});

  factory Data497.fromJson(Map<String, Object?> json) =>
      _$Data497FromJson(json);

  final List<Slots10> slots;

  Map<String, Object?> toJson() => _$Data497ToJson(this);
}
