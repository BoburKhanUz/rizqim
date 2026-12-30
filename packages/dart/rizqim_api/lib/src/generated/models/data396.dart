// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'requests.dart';

part 'data396.g.dart';

@JsonSerializable()
class Data396 {
  const Data396({required this.requests});

  factory Data396.fromJson(Map<String, Object?> json) =>
      _$Data396FromJson(json);

  final List<Requests> requests;

  Map<String, Object?> toJson() => _$Data396ToJson(this);
}
