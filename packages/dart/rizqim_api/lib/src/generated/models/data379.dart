// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'slots10.dart';

part 'data379.g.dart';

@JsonSerializable()
class Data379 {
  const Data379({required this.slots});

  factory Data379.fromJson(Map<String, Object?> json) =>
      _$Data379FromJson(json);

  final List<Slots10> slots;

  Map<String, Object?> toJson() => _$Data379ToJson(this);
}
