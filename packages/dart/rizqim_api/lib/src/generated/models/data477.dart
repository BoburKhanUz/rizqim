// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'slots10.dart';

part 'data477.g.dart';

@JsonSerializable()
class Data477 {
  const Data477({required this.slots});

  factory Data477.fromJson(Map<String, Object?> json) =>
      _$Data477FromJson(json);

  final List<Slots10> slots;

  Map<String, Object?> toJson() => _$Data477ToJson(this);
}
