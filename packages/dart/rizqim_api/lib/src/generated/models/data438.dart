// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'channel8.dart';
import 'branch19.dart';
import 'category.dart';
import 'products.dart';
import 'availability.dart';

part 'data438.g.dart';

@JsonSerializable()
class Data438 {
  const Data438({
    required this.channel,
    required this.menuVersion,
    required this.branch,
    required this.categories,
    required this.products,
    required this.availability,
  });

  factory Data438.fromJson(Map<String, Object?> json) =>
      _$Data438FromJson(json);

  final Channel8 channel;
  @JsonKey(name: 'menu_version')
  final String menuVersion;
  final Branch19 branch;
  final List<Category> categories;
  final List<Products> products;
  final Availability availability;

  Map<String, Object?> toJson() => _$Data438ToJson(this);
}
