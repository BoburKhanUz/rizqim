// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'store8.dart';
import 'branch18.dart';
import 'device13.dart';
import 'user25.dart';
import 'stations12.dart';
import 'station_routes.dart';
import 'printers.dart';
import 'staff32.dart';
import 'halls11.dart';
import 'tables5.dart';
import 'shift8.dart';
import 'quick_items.dart';
import 'offline3.dart';
import 'terminal_flow.dart';
import 'staff_pay.dart';
import 'format2.dart';
import 'tips8.dart';
import 'entitlements.dart';
import 'queue2.dart';
import 'booking_rules.dart';
import 'labels.dart';
import 'takeaway.dart';
import 'lan.dart';
import 'banquet.dart';
import 'kitchen_output3.dart';
import 'receipt15.dart';

part 'data456.g.dart';

@JsonSerializable()
class Data456 {
  const Data456({
    required this.serverTime,
    required this.menuVersion,
    required this.store,
    required this.branch,
    required this.device,
    required this.user,
    required this.stations,
    required this.stationRoutes,
    required this.printers,
    required this.staff,
    required this.halls,
    required this.tables,
    required this.shift,
    required this.quickItems,
    required this.offline,
    required this.terminalFlow,
    required this.staffPay,
    required this.format,
    required this.tips,
    required this.entitlements,
    required this.queue,
    required this.bookingRules,
    required this.labels,
    required this.takeaway,
    required this.lan,
    required this.banquet,
    required this.kitchenOutput,
    required this.receipt,
  });

  factory Data456.fromJson(Map<String, Object?> json) =>
      _$Data456FromJson(json);

  @JsonKey(name: 'server_time')
  final String serverTime;
  @JsonKey(name: 'menu_version')
  final String menuVersion;
  final Store8 store;
  final Branch18 branch;
  final Device13? device;
  final User25 user;
  final List<Stations12> stations;
  @JsonKey(name: 'station_routes')
  final StationRoutes stationRoutes;
  final List<Printers> printers;
  final List<Staff32> staff;
  final List<Halls11> halls;
  final List<Tables5> tables;
  final Shift8? shift;
  @JsonKey(name: 'quick_items')
  final List<QuickItems> quickItems;
  final Offline3 offline;
  @JsonKey(name: 'terminal_flow')
  final TerminalFlow? terminalFlow;
  @JsonKey(name: 'staff_pay')
  final StaffPay? staffPay;
  final Format2 format;
  final Tips8 tips;
  final Entitlements entitlements;
  final Queue2 queue;
  @JsonKey(name: 'booking_rules')
  final BookingRules? bookingRules;
  final Labels? labels;
  final Takeaway takeaway;
  final Lan? lan;
  final Banquet? banquet;
  @JsonKey(name: 'kitchen_output')
  final KitchenOutput3 kitchenOutput;
  final Receipt15 receipt;

  Map<String, Object?> toJson() => _$Data456ToJson(this);
}
