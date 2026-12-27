// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'device28.dart';
import 'store7.dart';
import 'branch23.dart';
import 'branches6.dart';
import 'app_release.dart';

part 'data486.g.dart';

@JsonSerializable()
class Data486 {
  const Data486({
    required this.device,
    required this.store,
    required this.branch,
    required this.branches,
    required this.appRelease,
  });

  factory Data486.fromJson(Map<String, Object?> json) =>
      _$Data486FromJson(json);

  final Device28 device;
  final Store7? store;
  final Branch23? branch;
  final List<Branches6> branches;
  @JsonKey(name: 'app_release')
  final AppRelease? appRelease;

  Map<String, Object?> toJson() => _$Data486ToJson(this);
}
