// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'requests.dart';

part 'data430.g.dart';

@JsonSerializable()
class Data430 {
  const Data430({required this.requests});

  factory Data430.fromJson(Map<String, Object?> json) =>
      _$Data430FromJson(json);

  final List<Requests> requests;

  Map<String, Object?> toJson() => _$Data430ToJson(this);
}
