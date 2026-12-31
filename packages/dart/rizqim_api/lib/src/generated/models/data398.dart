// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'requests.dart';

part 'data398.g.dart';

@JsonSerializable()
class Data398 {
  const Data398({required this.requests});

  factory Data398.fromJson(Map<String, Object?> json) =>
      _$Data398FromJson(json);

  final List<Requests> requests;

  Map<String, Object?> toJson() => _$Data398ToJson(this);
}
