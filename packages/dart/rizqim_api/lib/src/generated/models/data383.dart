// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'bookings.dart';

part 'data383.g.dart';

@JsonSerializable()
class Data383 {
  const Data383({required this.bookings});

  factory Data383.fromJson(Map<String, Object?> json) =>
      _$Data383FromJson(json);

  final List<Bookings> bookings;

  Map<String, Object?> toJson() => _$Data383ToJson(this);
}
