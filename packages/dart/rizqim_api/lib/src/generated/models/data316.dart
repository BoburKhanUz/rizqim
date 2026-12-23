// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'requests.dart';

part 'data316.g.dart';

@JsonSerializable()
class Data316 {
  const Data316({required this.requests});

  factory Data316.fromJson(Map<String, Object?> json) =>
      _$Data316FromJson(json);

  final List<Requests> requests;

  Map<String, Object?> toJson() => _$Data316ToJson(this);
}
