// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'extras.dart';

part 'data220.g.dart';

@JsonSerializable()
class Data220 {
  const Data220({required this.extras});

  factory Data220.fromJson(Map<String, Object?> json) =>
      _$Data220FromJson(json);

  final List<Extras> extras;

  Map<String, Object?> toJson() => _$Data220ToJson(this);
}
