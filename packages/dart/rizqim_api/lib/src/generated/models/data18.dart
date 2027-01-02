// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'go.dart';
import 'done_today.dart';

part 'data18.g.dart';

@JsonSerializable()
class Data18 {
  const Data18({required this.date, required this.go, required this.doneToday});

  factory Data18.fromJson(Map<String, Object?> json) => _$Data18FromJson(json);

  final String date;
  final List<Go> go;
  @JsonKey(name: 'done_today')
  final List<DoneToday> doneToday;

  Map<String, Object?> toJson() => _$Data18ToJson(this);
}
