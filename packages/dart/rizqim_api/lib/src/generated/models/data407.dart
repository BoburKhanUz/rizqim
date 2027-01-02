// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'events13.dart';
import 'dishes6.dart';
import 'osh4.dart';

part 'data407.g.dart';

@JsonSerializable()
class Data407 {
  const Data407({
    required this.branchId,
    required this.from,
    required this.to,
    required this.events,
    required this.dishes,
    required this.osh,
  });

  factory Data407.fromJson(Map<String, Object?> json) =>
      _$Data407FromJson(json);

  @JsonKey(name: 'branch_id')
  final int branchId;
  final String from;
  final String to;
  final List<Events13> events;
  final List<Dishes6> dishes;
  final Osh4 osh;

  Map<String, Object?> toJson() => _$Data407ToJson(this);
}
