// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'region.dart';
import 'district.dart';
import 'districts.dart';
import 'categories.dart';
import 'kinds.dart';
import 'texts.dart';
import 'commission.dart';

part 'data2.g.dart';

@JsonSerializable()
class Data2 {
  const Data2({
    required this.id,
    required this.name,
    required this.area,
    required this.region,
    required this.district,
    required this.districts,
    required this.categories,
    required this.kinds,
    required this.texts,
    required this.commission,
  });

  factory Data2.fromJson(Map<String, Object?> json) => _$Data2FromJson(json);

  final int id;
  final String name;
  final String area;
  final Region region;
  final District? district;
  final List<Districts> districts;
  final List<Categories> categories;
  final List<Kinds> kinds;
  final Texts texts;
  final Commission commission;

  Map<String, Object?> toJson() => _$Data2ToJson(this);
}
