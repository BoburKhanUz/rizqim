// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'count6.dart';

part 'data342.g.dart';

@JsonSerializable()
class Data342 {
  const Data342({required this.count});

  factory Data342.fromJson(Map<String, Object?> json) =>
      _$Data342FromJson(json);

  final Count6 count;

  Map<String, Object?> toJson() => _$Data342ToJson(this);
}
