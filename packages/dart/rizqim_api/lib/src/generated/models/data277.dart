// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'bookings.dart';

part 'data277.g.dart';

@JsonSerializable()
class Data277 {
  const Data277({required this.bookings});

  factory Data277.fromJson(Map<String, Object?> json) =>
      _$Data277FromJson(json);

  final List<Bookings> bookings;

  Map<String, Object?> toJson() => _$Data277ToJson(this);
}
