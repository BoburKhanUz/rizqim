// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'device28.dart';
import 'store8.dart';
import 'branch23.dart';
import 'branches7.dart';
import 'app_release.dart';

part 'data510.g.dart';

@JsonSerializable()
class Data510 {
  const Data510({
    required this.device,
    required this.store,
    required this.branch,
    required this.branches,
    required this.appRelease,
  });

  factory Data510.fromJson(Map<String, Object?> json) =>
      _$Data510FromJson(json);

  final Device28 device;
  final Store8? store;
  final Branch23? branch;
  final List<Branches7> branches;
  @JsonKey(name: 'app_release')
  final AppRelease? appRelease;

  Map<String, Object?> toJson() => _$Data510ToJson(this);
}
