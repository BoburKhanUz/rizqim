// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'user35.dart';
import 'store7.dart';
import 'branches6.dart';
import 'linked_stores.dart';
import 'features.dart';
import 'alert.dart';
import 'app.dart';

part 'data508.g.dart';

@JsonSerializable()
class Data508 {
  const Data508({
    required this.user,
    required this.store,
    required this.branches,
    required this.linkedStores,
    required this.permissions,
    required this.features,
    required this.alert,
    required this.app,
    required this.serverTime,
  });

  factory Data508.fromJson(Map<String, Object?> json) =>
      _$Data508FromJson(json);

  final User35 user;
  final Store7 store;
  final List<Branches6> branches;
  @JsonKey(name: 'linked_stores')
  final List<LinkedStores> linkedStores;
  final List<String> permissions;
  final Features features;
  final Alert alert;
  final App app;
  @JsonKey(name: 'server_time')
  final String serverTime;

  Map<String, Object?> toJson() => _$Data508ToJson(this);
}
