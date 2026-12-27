// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'extras.dart';

part 'data178.g.dart';

@JsonSerializable()
class Data178 {
  const Data178({required this.extras});

  factory Data178.fromJson(Map<String, Object?> json) =>
      _$Data178FromJson(json);

  final List<Extras> extras;

  Map<String, Object?> toJson() => _$Data178ToJson(this);
}
