// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'bill6.dart';

part 'data479.g.dart';

@JsonSerializable()
class Data479 {
  const Data479({required this.bill});

  factory Data479.fromJson(Map<String, Object?> json) =>
      _$Data479FromJson(json);

  final Bill6 bill;

  Map<String, Object?> toJson() => _$Data479ToJson(this);
}
